<?php

namespace App\Services\Rag\Answering;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SourceAvailability;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Lit les sources des réponses affichées dans le chat (docs/ai.md § 23), en trois requêtes quel que soit le
 * nombre de messages ou de sources : les lignes de `message_sources`, puis les morceaux et les documents
 * qu'elles visent.
 *
 * Le texte d'un extrait vient de `document_chunks` (jamais recopié) et seulement des morceaux et documents
 * DU compte demandé : une ligne qui viserait le morceau d'un autre compte n'en montre ni le texte ni
 * le lien. Les conversations sont déjà celles du compte (`Chat::conversation()`).
 */
final class MessageSourceReader
{
    /** Longueur au-delà de laquelle l'extrait est raccourci et le passage entier se déplie. */
    public const int EXCERPT_CHARACTERS = 220;

    /** Un extrait n'est pas coupé avant cette longueur, même s'il n'y a pas d'espace plus loin. */
    private const int EXCERPT_MIN_CHARACTERS = 120;

    /**
     * @param  Collection<int, Message>  $messages
     * @return array<int, MessageSourceSet> Par identifiant de message (seulement les réponses qui ont des sources à montrer).
     */
    public function forMessages(User $user, Collection $messages): array
    {
        $answerIds = $messages
            ->filter(fn (Message $message): bool => $message->role === MessageRole::Assistant
                && $message->status !== MessageStatus::NotFound
                && $message->status !== MessageStatus::Failed)
            ->pluck('id')
            ->all();

        if ($answerIds === []) {
            return [];
        }

        $rows = MessageSource::query()
            ->whereIn('message_id', $answerIds)
            // Les lignes elles-mêmes ne sont lues que pour les conversations du compte, quel que soit l'appelant.
            ->whereHas('message.conversation', fn ($conversation) => $conversation->where('user_id', $user->id))
            ->orderBy('message_id')
            ->orderBy('citation_number')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $chunks = $this->chunks($user, $rows);
        $documents = $this->documents($user, $rows);
        $statuses = $messages->mapWithKeys(fn (Message $message): array => [$message->id => $message->status])->all();

        $sets = [];

        foreach ($rows->groupBy('message_id') as $messageId => $messageRows) {
            $views = $messageRows
                ->map(fn (MessageSource $row): SourceView => $this->view($row, $chunks, $documents))
                ->values()
                ->all();

            $set = $this->setFor($statuses[$messageId] ?? null, $views);

            if (! $set->isEmpty()) {
                $sets[(int) $messageId] = $set;
            }
        }

        return $sets;
    }

    /**
     * Réponse complète sans citation : tous les extraits envoyés, repliés. Réponse arrêtée ou interrompue :
     * seulement ce que son texte partiel cite.
     *
     * @param  list<SourceView>  $views
     */
    private function setFor(?MessageStatus $status, array $views): MessageSourceSet
    {
        $cited = array_values(array_filter($views, static fn (SourceView $view): bool => $view->cited));

        if ($cited !== []) {
            // Affichées « 1, 2, 3 » même si le modèle a cité les extraits 2 et 4 ; l’ancre garde le numéro enregistré.
            return new MessageSourceSet(cited: array_map(
                static fn (SourceView $view, int $index): SourceView => $view->shownAs($index + 1),
                $cited,
                array_keys($cited),
            ));
        }

        return $status === MessageStatus::Completed ? new MessageSourceSet(consulted: $views) : new MessageSourceSet;
    }

    /**
     * @param  Collection<int, MessageSource>  $rows
     * @return Collection<int, DocumentChunk>
     */
    private function chunks(User $user, Collection $rows): Collection
    {
        $ids = $rows->pluck('document_chunk_id')->filter()->unique()->values()->all();

        if ($ids === []) {
            return new Collection;
        }

        return DocumentChunk::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $ids)
            ->get(['id', 'content'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, MessageSource>  $rows
     * @return Collection<int, Document>
     */
    private function documents(User $user, Collection $rows): Collection
    {
        $ids = $rows->pluck('document_id')->filter()->unique()->values()->all();

        if ($ids === []) {
            return new Collection;
        }

        return Document::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $ids)
            ->get(['id', 'user_id', 'user_date', 'detected_date', 'created_at'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, DocumentChunk>  $chunks
     * @param  Collection<int, Document>  $documents
     */
    private function view(MessageSource $row, Collection $chunks, Collection $documents): SourceView
    {
        $document = $row->document_id !== null ? $documents->get($row->document_id) : null;
        $chunk = $row->document_chunk_id !== null ? $chunks->get($row->document_chunk_id) : null;

        // Le document n'est plus au compte (ou n'existe plus) : titre et numéro seulement.
        $availability = match (true) {
            $document === null => SourceAvailability::DocumentDeleted,
            $chunk === null => SourceAvailability::PassageChanged,
            default => SourceAvailability::Available,
        };

        $passage = $chunk !== null ? $this->withoutCellSeparators($chunk->content) : null;

        return new SourceView(
            messageId: $row->message_id,
            number: $row->citation_number,
            title: $row->document_title,
            cited: $row->cited,
            availability: $availability,
            documentUrl: $document !== null ? route('documents.show', $document) : null,
            dateLabel: $document?->documentDate()?->label(),
            excerpt: $passage !== null ? $this->excerpt($passage) : null,
            passage: $passage,
        );
    }

    /**
     * Les « | » séparent les cellules des tableaux lus dans les documents : utiles au modèle et à la
     * recherche, ils sont illisibles à l'écran.
     */
    private function withoutCellSeparators(string $text): string
    {
        // Des cellules vides se suivent (« | | ») : toute la série compte pour un seul séparateur.
        $trimmed = (string) preg_replace('/^[ \t]*(?:\|[ \t]*)+|(?:[ \t]*\|)+[ \t]*$/m', '', $text);

        return (string) preg_replace('/ (?:\| )+/', ' · ', $trimmed);
    }

    /**
     * Début du passage coupé en fin de mot, ou null si le passage entier tient dans l'extrait.
     */
    private function excerpt(string $passage): ?string
    {
        if (mb_strlen($passage) <= self::EXCERPT_CHARACTERS) {
            return null;
        }

        $head = mb_substr($passage, 0, self::EXCERPT_CHARACTERS);
        $lastSpace = mb_strrpos($head, ' ');

        if ($lastSpace !== false && $lastSpace >= self::EXCERPT_MIN_CHARACTERS) {
            $head = mb_substr($head, 0, $lastSpace);
        }

        return rtrim($head, " \t\n\r,;:.-").'…';
    }
}
