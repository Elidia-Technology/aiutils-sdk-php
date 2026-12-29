<?php

declare(strict_types=1);

namespace AiUtils;

use AiUtils\Internal\HttpTransport;
use AiUtils\Resources\Account;
use AiUtils\Resources\Audio;
use AiUtils\Resources\Batch;
use AiUtils\Resources\Billing;
use AiUtils\Resources\ChatCompletions;
use AiUtils\Resources\Embeddings;
use AiUtils\Resources\Files;
use AiUtils\Resources\Generations;
use AiUtils\Resources\Images;
use AiUtils\Resources\Messages;
use AiUtils\Resources\Models;
use AiUtils\Resources\Quantum;
use AiUtils\Resources\Rag;
use AiUtils\Resources\Referrals;
use AiUtils\Resources\Teams;
use AiUtils\Resources\Tools;
use AiUtils\Resources\Usage;
use AiUtils\Resources\Vault;
use AiUtils\Resources\Wallet;
use AiUtils\Resources\Webhooks;

/**
 * The AiUtils Developer API client.
 *
 * Construct once with an API key and use the namespaced resource
 * properties (`chat`, `images`, `wallet`, ...) to call the API:
 *
 * ```php
 * $client = new AiUtils('ak-...');
 * $response = $client->chat->create([
 *     'model' => 'gpt-4o-mini',
 *     'messages' => [['role' => 'user', 'content' => 'Hello!']],
 * ]);
 * ```
 */
final class AiUtils
{
    public const DEFAULT_BASE_URL = 'https://developer-api.aiutils.io';
    public const API_VERSION = '2026-07-01';
    public const SDK_VERSION = '1.0.0';

    private readonly HttpTransport $transport;

    /** Chat completions — synchronous and streaming text generation. */
    public readonly ChatCompletions $chat;

    /** Image generation. */
    public readonly Images $images;

    /** Anthropic Messages — synchronous and streaming text generation. */
    public readonly Messages $messages;

    /** Embeddings. */
    public readonly Embeddings $embeddings;

    /** Async media generations (image/video/audio/3D background jobs). */
    public readonly Generations $generations;

    /** Model catalog and pricing. */
    public readonly Models $models;

    /** DT wallet balance and transaction history. */
    public readonly Wallet $wallet;

    /** Vault subscription — the paid tier of file storage. */
    public readonly Vault $vault;

    /** Audio transcription (speech-to-text). */
    public readonly Audio $audio;

    /** Account identity and notifications. */
    public readonly Account $account;

    /** DT top-up packs, checkout, and invoicing. */
    public readonly Billing $billing;

    /** RAG — ingest and search your own documents. */
    public readonly Rag $rag;

    /** Webhook configuration and delivery history. */
    public readonly Webhooks $webhooks;

    /** File uploads. */
    public readonly Files $files;

    /** Platform tool catalog and execution. */
    public readonly Tools $tools;

    /** Batch request submission. */
    public readonly Batch $batch;

    /** Team collaboration and API key assignment. */
    public readonly Teams $teams;

    /** Usage and analytics. */
    public readonly Usage $usage;

    /** Developer referral program. */
    public readonly Referrals $referrals;

    /** Quantum computing — backends, circuits, QUBO annealing. */
    public readonly Quantum $quantum;

    public function __construct(string $apiKey, ?AiUtilsOptions $options = null)
    {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('aiutils: API key must not be empty');
        }

        $options ??= new AiUtilsOptions();

        $this->transport = new HttpTransport(
            apiKey: $apiKey,
            baseUrl: $options->baseUrl ?? self::DEFAULT_BASE_URL,
            timeout: $options->timeout,
            maxRetries: $options->maxRetries,
            httpClient: $options->httpClient,
            apiVersion: self::API_VERSION,
            userAgent: 'aiutils-php/' . self::SDK_VERSION,
        );

        $this->chat = new ChatCompletions($this->transport);
        $this->images = new Images($this->transport);
        $this->messages = new Messages($this->transport);
        $this->embeddings = new Embeddings($this->transport);
        $this->generations = new Generations($this->transport);
        $this->models = new Models($this->transport);
        $this->wallet = new Wallet($this->transport);
        $this->vault = new Vault($this->transport);
        $this->audio = new Audio($this->transport);
        $this->account = new Account($this->transport);
        $this->billing = new Billing($this->transport);
        $this->rag = new Rag($this->transport);
        $this->webhooks = new Webhooks($this->transport);
        $this->files = new Files($this->transport);
        $this->tools = new Tools($this->transport);
        $this->batch = new Batch($this->transport);
        $this->teams = new Teams($this->transport);
        $this->usage = new Usage($this->transport);
        $this->referrals = new Referrals($this->transport);
        $this->quantum = new Quantum($this->transport);
    }
}
