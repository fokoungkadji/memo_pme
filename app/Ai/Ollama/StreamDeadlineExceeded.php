<?php

namespace App\Ai\Ollama;

use RuntimeException;

/**
 * Signal interne de NdjsonReader : la durée totale d'un flux est dépassée.
 * OllamaClient le transforme en AiTimeoutException.
 */
final class StreamDeadlineExceeded extends RuntimeException {}
