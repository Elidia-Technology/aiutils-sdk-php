<?php

declare(strict_types=1);

namespace AiUtils\Internal;

use Psr\Http\Message\StreamInterface;

/**
 * Parses a `text/event-stream` body into a sequence of SSE events.
 *
 * Internal use only — consumed by the streaming methods on the Chat
 * and Generations resources.
 *
 * @internal
 */
final class SseParser
{
    private function __construct()
    {
    }

    /**
     * Reads a PSR-7 stream line by line and yields decoded SSE events.
     *
     * Each yielded value is an associative array:
     *   - ['data' => string, 'done' => false]  for a normal event
     *   - ['data' => null,   'done' => true]    for the `[DONE]` sentinel
     *
     * Blank lines and comment lines (starting with `:`) are skipped,
     * matching the behavior of the reference Go SDK's SSE reader.
     *
     * @return \Generator<int, array{data: ?string, done: bool}>
     */
    public static function events(StreamInterface $stream): \Generator
    {
        $buffer = '';

        while (!$stream->eof()) {
            $chunk = $stream->read(8192);
            if ($chunk === '') {
                // Avoid a tight busy-loop if the stream stalls momentarily.
                continue;
            }
            $buffer .= $chunk;

            while (($newlinePos = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $newlinePos);
                $buffer = substr($buffer, $newlinePos + 1);

                $event = self::parseLine(rtrim($line, "\r"));
                if ($event === null) {
                    continue;
                }
                yield $event;
                if ($event['done']) {
                    return;
                }
            }
        }

        // Flush a trailing line that wasn't newline-terminated.
        $line = rtrim($buffer, "\r");
        $event = self::parseLine($line);
        if ($event !== null) {
            yield $event;
        }
    }

    /**
     * @return array{data: ?string, done: bool}|null
     */
    private static function parseLine(string $line): ?array
    {
        if ($line === '' || str_starts_with($line, ':')) {
            return null;
        }

        if (!str_starts_with($line, 'data: ')) {
            return null;
        }

        $data = substr($line, 6);
        if ($data === '[DONE]') {
            return ['data' => null, 'done' => true];
        }

        return ['data' => $data, 'done' => false];
    }
}
