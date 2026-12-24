<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\SentenceSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SentenceSplitterTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        return array_map(
            static fn (array $span): string => substr($text, $span[0], $span[1] - $span[0]),
            (new SentenceSplitter)->split($text),
        );
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function cases(): array
    {
        return [
            'phrases simples' => [
                'Il pleut. Nous restons ici ! Pourquoi partir ? Parce que.',
                ['Il pleut.', 'Nous restons ici !', 'Pourquoi partir ?', 'Parce que.'],
            ],
            'civilités' => [
                'M. Dupont a écrit à Mme Martin et à Mlle Durand. Dr Petit répondra.',
                ['M. Dupont a écrit à Mme Martin et à Mlle Durand.', 'Dr Petit répondra.'],
            ],
            'article et numéro' => [
                'Voir l\'art. 12 du contrat, p. 4, n° 5. La suite est claire.',
                ['Voir l\'art. 12 du contrat, p. 4, n° 5.', 'La suite est claire.'],
            ],
            'etc. et p. ex.' => [
                'Les frais (transport, repas, etc. Tous inclus) sont dus, p. ex. en mars. Fin.',
                ['Les frais (transport, repas, etc. Tous inclus) sont dus, p. ex. en mars.', 'Fin.'],
            ],
            'initiales et sigles' => [
                'J. Dupont dirige la S.A. Martin. Elle est à Lyon.',
                ['J. Dupont dirige la S.A. Martin.', 'Elle est à Lyon.'],
            ],
            'nombres français' => [
                'Le taux est de 1,5 % par an. Le total est de 1 250,00 € HT. Merci.',
                ['Le taux est de 1,5 % par an.', 'Le total est de 1 250,00 € HT.', 'Merci.'],
            ],
            'dates' => [
                'Signé le 12/03/2026 à Paris. Livré le 3 janv. 2026 chez le client. Reçu.',
                ['Signé le 12/03/2026 à Paris.', 'Livré le 3 janv. 2026 chez le client.', 'Reçu.'],
            ],
            'version et décimale' => [
                'La version 2.3.1 est sortie. Elle coûte 12.50 euros.',
                ['La version 2.3.1 est sortie.', 'Elle coûte 12.50 euros.'],
            ],
            'fin de phrase sur un chiffre ou une minuscule' => [
                'Il y avait 12 personnes. 3 sont parties. puis rien.',
                ['Il y avait 12 personnes.', '3 sont parties. puis rien.'],
            ],
            'guillemets et points de suspension' => [
                'Il a dit « oui ». « Non », a-t-elle répondu… Puis elle est partie.',
                ['Il a dit « oui ».', '« Non », a-t-elle répondu…', 'Puis elle est partie.'],
            ],
            'retour à la ligne dans une phrase' => [
                "Une phrase sur\nplusieurs lignes. Une autre\nsuit.",
                ["Une phrase sur\nplusieurs lignes.", "Une autre\nsuit."],
            ],
            'retours Windows' => [
                "Première phrase.\r\nDeuxième phrase.",
                ['Première phrase.', 'Deuxième phrase.'],
            ],
            'numéro d’article en tête de titre' => [
                'Article 1. Engagement et fonction',
                ['Article 1. Engagement et fonction'],
            ],
            'numéro de chapitre en chiffres romains' => [
                'Chapitre IV. Les congés payés',
                ['Chapitre IV. Les congés payés'],
            ],
            'article cité à la fin d’une phrase' => [
                'Voir l’article 3. Le salarié accepte.',
                ['Voir l’article 3.', 'Le salarié accepte.'],
            ],
            'sans ponctuation' => [
                'Un texte sans aucune ponctuation finale',
                ['Un texte sans aucune ponctuation finale'],
            ],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('cases')]
    public function test_it_splits_french_sentences(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->sentences($text));
    }

    public function test_it_returns_nothing_for_an_empty_or_blank_text(): void
    {
        $this->assertSame([], (new SentenceSplitter)->split(''));
        $this->assertSame([], (new SentenceSplitter)->split("  \n "));
    }

    public function test_offsets_are_byte_offsets_of_the_given_text(): void
    {
        $text = 'Élève ravi 😀. Très bien.';
        [$first, $second] = (new SentenceSplitter)->split($text);

        $this->assertSame(0, $first[0]);
        $this->assertSame('Très bien.', substr($text, $second[0], $second[1] - $second[0]));
    }
}
