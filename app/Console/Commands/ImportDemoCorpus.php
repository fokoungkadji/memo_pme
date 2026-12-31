<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SelectsDemoAccount;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use App\Support\DemoCorpus;
use App\Support\DocumentTypeDetector;
use App\Support\DocumentUploadRules;
use App\Support\Duration;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * Dépose le corpus de démonstration dans un compte existant, par le même chemin que le site :
 * mêmes règles (`DocumentUploadRules`), même service (`DocumentService::store`) et même limite
 * de dépôts par heure, jamais contournée. Les fichiers déjà déposés sont sautés : relancer la
 * commande une heure plus tard continue le dépôt.
 */
#[Signature('demo:import-corpus {user : Numéro du compte de démonstration} {--dry-run : Affiche ce qui serait fait, sans rien écrire} {--force : Sans demander de confirmation}')]
#[Description('Dépose le corpus de démonstration fictif dans un compte')]
class ImportDemoCorpus extends Command
{
    use SelectsDemoAccount;

    public function handle(DocumentService $documents, DocumentTypeDetector $detector, TextExtractionService $extractor): int
    {
        $account = $this->demoAccount();

        if ($account === null) {
            return self::FAILURE;
        }

        if (! Gate::forUser($account)->allows('create', Document::class)) {
            $this->error('Ce compte n’a pas le droit de déposer un document.');

            return self::FAILURE;
        }

        if (DemoCorpus::files() === []) {
            $this->error('Corpus introuvable dans demo/corpus/documents.');

            return self::FAILURE;
        }

        $present = $account->documents()->pluck('original_name')->all();
        $missing = array_values(array_filter(
            DemoCorpus::files(),
            fn (string $path): bool => ! in_array(basename($path), $present, true),
        ));
        $this->info(sprintf('Compte %d (%s) : %d document(s) du corpus à déposer.', $account->id, $account->email, count($missing)));

        if ($this->option('dry-run')) {
            foreach ($missing as $path) {
                $this->line('  '.basename($path));
            }

            return self::SUCCESS;
        }

        if ($missing !== [] && ! $this->option('force') && ! $this->confirm('Déposer le corpus dans ce compte ?')) {
            $this->warn('Rien n’a été déposé.');

            return self::FAILURE;
        }

        return $this->deposit($account, $missing, $documents, $detector, $extractor);
    }

    /**
     * @param  list<string>  $paths
     */
    private function deposit(User $account, array $paths, DocumentService $documents, DocumentTypeDetector $detector, TextExtractionService $extractor): int
    {
        $limit = DocumentUploadRules::limit($account);
        $deposited = 0;
        $refused = 0;

        foreach ($paths as $path) {
            $file = new UploadedFile($path, basename($path), null, null, true);
            $validator = Validator::make(['file' => $file], ['file' => DocumentUploadRules::rules()['file']], DocumentUploadRules::messages());
            $type = $validator->fails() ? null : $detector->detect($path);

            if ($type === null) {
                $this->error(basename($path).' refusé : '.($validator->errors()->first('file') ?: __('documents.invalid_type')));
                $refused++;

                continue;
            }

            try {
                $text = $extractor->extract($type, $path)->text;
            } catch (ExtractionException) {
                $text = null;
            }

            // Comptage et contrôle en une opération : le site peut déposer en même temps sur ce compte.
            if (RateLimiter::hit($limit['key'], $limit['decay']) > $limit['max']) {
                $this->warn(sprintf(
                    'Limite de dépôts atteinte : %d document(s) restent à déposer. Relancez la commande dans %s.',
                    count($paths) - $deposited - $refused,
                    Duration::format(RateLimiter::availableIn($limit['key'])),
                ));

                break;
            }

            $documents->store($account, $file, $type, DemoCorpus::titleOf(DemoCorpus::path(), $path, $text), null);
            $this->line('  '.basename($path).' déposé');
            $deposited++;
        }

        $this->info("{$deposited} document(s) déposé(s), {$refused} refusé(s).");

        return $refused === 0 ? self::SUCCESS : self::FAILURE;
    }
}
