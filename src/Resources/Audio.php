<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Audio API — speech-to-text transcription.
 *
 * Mirrors the OpenAI-style transcription contract: send the model and an
 * audio URL and receive the transcript. The gateway accepts a JSON body
 * (`AudioTranscriptionRequest`), not a multipart upload, and bills the
 * developer's DT for the vendor cost of the run.
 */
final class Audio
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Transcribes an audio file referenced by a data URI or a public https
     * URL, returning the transcript text.
     *
     * The gateway only accepts a URL (or data URI) — a local file path is
     * rejected server-side. Use Files::upload() first when you have a local
     * file and want it hosted by the platform.
     *
     * @param array{
     *     model: string,
     *     audio_url: string,
     *     language?: string,
     *     prompt?: string,
     *     timeout?: int,
     * } $request
     * @return array<string, mixed>
     */
    public function transcribe(array $request): array
    {
        return $this->transport->request('POST', '/v1/audio/transcriptions', $request);
    }
}
