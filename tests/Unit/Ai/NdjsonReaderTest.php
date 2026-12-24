<?php

namespace Tests\Unit\Ai;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Ollama\NdjsonReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Fixtures\ChunkedStream;

class NdjsonReaderTest extends TestCase
{
    /**
     * @return array<string, array{list<string>}>
     */
    public static function chunkings(): array
    {
        return [
            'une ligne par morceau' => [["{\"n\":1}\n", "{\"n\":2}\n", "{\"n\":3}\n"]],
            'toutes les lignes dans un seul morceau' => [["{\"n\":1}\n{\"n\":2}\n{\"n\":3}\n"]],
            'ligne coupée au milieu du JSON' => [["{\"n\":1}\n{\"n", "\":2}\n{\"n\":3}\n"]],
            'ligne coupée en trois morceaux' => [["{\"n\":1}\n{", '"n":', "2}\n{\"n\":3}\n"]],
            'fin de ligne seule dans un morceau' => [['{"n":1}', "\n", "{\"n\":2}\n{\"n\":3}", "\n"]],
            'lignes vides et fins de ligne Windows' => [["{\"n\":1}\r\n\n", "\n{\"n\":2}\r\n{\"n\":3}\r\n"]],
            'dernière ligne sans fin de ligne' => [["{\"n\":1}\n{\"n\":2}\n", '{"n":3}']],
        ];
    }

    /**
     * @param  list<string>  $chunks
     */
    #[DataProvider('chunkings')]
    public function test_each_json_line_is_given_whole_whatever_the_chunking(array $chunks): void
    {
        $stream = new ChunkedStream($chunks);

        $lines = iterator_to_array(NdjsonReader::lines($stream, 'ollama'), false);

        $this->assertSame([['n' => 1], ['n' => 2], ['n' => 3]], $lines);
        $this->assertTrue($stream->closed);
    }

    public function test_a_line_is_given_as_soon_as_it_is_complete_without_waiting_for_the_end(): void
    {
        $stream = new ChunkedStream(["{\"n\":1}\n", "{\"n\":2}\n", "{\"n\":3}\n"]);

        $lines = NdjsonReader::lines($stream, 'ollama');

        $this->assertSame(['n' => 1], $lines->current());
        $this->assertSame(1, $stream->reads);
    }

    public function test_stopping_the_reading_closes_the_stream_and_reads_nothing_more(): void
    {
        $stream = new ChunkedStream(["{\"n\":1}\n", "{\"n\":2}\n", "{\"n\":3}\n", "{\"n\":4}\n"]);

        foreach (NdjsonReader::lines($stream, 'ollama') as $line) {
            if ($line['n'] === 2) {
                break;
            }
        }

        $this->assertTrue($stream->closed);
        $this->assertSame(2, $stream->reads);
    }

    public function test_an_unreadable_line_is_refused_and_the_stream_closed(): void
    {
        $stream = new ChunkedStream(["{\"n\":1}\n", "pas du json\n"]);

        try {
            iterator_to_array(NdjsonReader::lines($stream, 'ollama'), false);
            $this->fail('Une ligne illisible aurait dû être refusée.');
        } catch (AiProviderException $exception) {
            $this->assertStringContainsString('illisible', $exception->getMessage());
            $this->assertStringNotContainsString('pas du json', $exception->getMessage());
        }

        $this->assertTrue($stream->closed);
    }

    public function test_a_json_line_that_is_not_an_object_is_refused(): void
    {
        $this->expectException(AiProviderException::class);

        iterator_to_array(NdjsonReader::lines(new ChunkedStream(["\"texte\"\n"]), 'ollama'), false);
    }

    public function test_a_network_failure_while_reading_becomes_a_connection_error(): void
    {
        $stream = new ChunkedStream(["{\"n\":1}\n", new RuntimeException('timed out')]);

        try {
            iterator_to_array(NdjsonReader::lines($stream, 'ollama'), false);
            $this->fail('Une coupure réseau aurait dû être signalée.');
        } catch (AiProviderException $exception) {
            $this->assertStringContainsString('ne répond pas', $exception->getMessage());
            $this->assertInstanceOf(RuntimeException::class, $exception->getPrevious());
        }

        $this->assertTrue($stream->closed);
    }

    /**
     * En flux, Guzzle limite chaque silence (read_timeout) mais pas la durée totale :
     * un serveur qui envoie un morceau de temps en temps ne doit pas dépasser le délai.
     */
    public function test_a_stream_that_lasts_longer_than_the_timeout_is_stopped(): void
    {
        $slowPiece = function (): string {
            usleep(20_000);

            return "{\"n\":1}\n";
        };
        $stream = new ChunkedStream([$slowPiece, $slowPiece, $slowPiece, $slowPiece]);
        $lines = [];

        try {
            foreach (NdjsonReader::lines($stream, 'ollama', timeoutSeconds: 0.03) as $line) {
                $lines[] = $line;
            }
            $this->fail('Un flux trop long aurait dû être arrêté.');
        } catch (AiProviderException $exception) {
            $this->assertStringContainsString('délai dépassé', $exception->getMessage());
        }

        $this->assertCount(2, $lines);
        $this->assertSame(2, $stream->reads);
        $this->assertTrue($stream->closed);
    }

    public function test_a_stream_within_the_timeout_is_read_entirely(): void
    {
        $stream = new ChunkedStream(["{\"n\":1}\n", "{\"n\":2}\n"]);

        $lines = iterator_to_array(NdjsonReader::lines($stream, 'ollama', timeoutSeconds: 60), false);

        $this->assertCount(2, $lines);
    }

    public function test_a_line_that_never_ends_is_refused_instead_of_filling_the_memory(): void
    {
        $chunk = str_repeat('a', 64 * 1024);
        $stream = new ChunkedStream(array_fill(0, (int) (NdjsonReader::MAX_LINE_BYTES / strlen($chunk)) + 2, $chunk));

        $this->expectException(AiProviderException::class);

        iterator_to_array(NdjsonReader::lines($stream, 'ollama'), false);
    }
}
