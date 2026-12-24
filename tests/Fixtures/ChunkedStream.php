<?php

namespace Tests\Fixtures;

use Closure;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * Corps de réponse HTTP qui arrive en plusieurs morceaux, comme un vrai flux
 * réseau : chaque `read()` rend exactement le morceau suivant (une ligne JSON
 * peut donc être coupée en deux). Compte les lectures et note la fermeture,
 * pour vérifier qu'un flux abandonné n'est plus lu et que la connexion est fermée.
 * Un morceau qui est une exception est levé à sa lecture (coupure réseau) ;
 * une fonction est appelée et son résultat rendu (serveur lent).
 */
final class ChunkedStream implements StreamInterface
{
    public int $reads = 0;

    public bool $closed = false;

    /**
     * @param  list<string|Throwable|Closure(): string>  $chunks
     */
    public function __construct(private array $chunks) {}

    public function read(int $length): string
    {
        if ($this->closed) {
            throw new RuntimeException('Flux déjà fermé.');
        }

        $this->reads++;
        $chunk = array_shift($this->chunks) ?? '';

        if ($chunk instanceof Throwable) {
            throw $chunk;
        }

        return $chunk instanceof Closure ? $chunk() : $chunk;
    }

    public function eof(): bool
    {
        return $this->closed || $this->chunks === [];
    }

    public function close(): void
    {
        $this->closed = true;
    }

    public function detach()
    {
        $this->close();

        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return 0;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('Flux non repositionnable.');
    }

    public function rewind(): void
    {
        throw new RuntimeException('Flux non repositionnable.');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('Flux en lecture seule.');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function getContents(): string
    {
        $contents = '';

        while (! $this->eof()) {
            $contents .= $this->read(8192);
        }

        return $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }

    public function __toString(): string
    {
        return $this->getContents();
    }
}
