<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * RAG resource — unified retrieval-augmented generation.
 *
 * One RAG serving every data kind, separated by `collection`: your own
 * document corpora, agent self-learning data, and admin-curated datasets.
 * Ingestion and search are free. Search returns matching chunks, never a
 * written answer — pass those chunks to a model yourself.
 */
final class Rag
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Creates a collection, or returns the existing one with that name.
     * `kind` is one of `user`, `self_learning` or `admin`.
     *
     * @return array<string, mixed>
     */
    public function createCollection(string $name, string $kind = 'user', ?string $description = null): array
    {
        return $this->transport->request('POST', '/v1/rag/collections', [
            'name' => $name,
            'kind' => $kind,
            'description' => $description,
        ]);
    }

    /**
     * Lists this developer's collections with document and chunk counts.
     *
     * @return list<array<string, mixed>>
     */
    public function listCollections(): array
    {
        $result = $this->transport->request('GET', '/v1/rag/collections');

        return $result['collections'] ?? [];
    }

    /**
     * Deletes a collection with all its documents and chunks. Not reversible.
     *
     * @return array<string, mixed>
     */
    public function deleteCollection(string $name): array
    {
        return $this->transport->request('DELETE', '/v1/rag/collections/' . $name);
    }

    /**
     * Chunks, embeds and stores content in a collection, creating the
     * collection if needed. Re-ingesting identical content is a no-op and
     * reports `skipped: true`.
     *
     * @param array<string, mixed>|null $meta
     * @return array<string, mixed>
     */
    public function ingest(
        string $collection,
        string $content,
        ?string $title = null,
        string $sourceType = 'text',
        ?string $sourceRef = null,
        string $kind = 'user',
        ?array $meta = null,
    ): array {
        return $this->transport->request('POST', '/v1/rag/ingest', [
            'collection' => $collection,
            'content' => $content,
            'title' => $title,
            'source_type' => $sourceType,
            'source_ref' => $sourceRef,
            'kind' => $kind,
            'meta' => $meta,
        ]);
    }

    /**
     * Hybrid search — semantic similarity blended with keyword matching.
     * Returns matching chunks, never a written answer. `collection=null`
     * searches all collections; `semantic_weight` shifts the blend (1.0 is
     * pure vector search, 0.0 pure keyword); `rerank=true` reorders results
     * with a cross-encoder.
     *
     * @return list<array<string, mixed>>
     */
    public function search(
        string $query,
        ?string $collection = null,
        int $topK = 5,
        float $semanticWeight = 0.7,
        bool $rerank = false,
        bool $includeSelfLearning = false,
    ): array {
        $result = $this->transport->request('POST', '/v1/rag/search', [
            'query' => $query,
            'collection' => $collection,
            'top_k' => $topK,
            'semantic_weight' => $semanticWeight,
            'rerank' => $rerank,
            'include_self_learning' => $includeSelfLearning,
        ]);

        return $result['results'] ?? [];
    }

    /**
     * The platform's curated corpora, largest first — each entry carries
     * `name`, `family` and an approximate row count. `samples=true` adds a
     * real excerpt from each, which is what makes the list usable.
     *
     * @return list<array<string, mixed>>
     */
    public function corpora(?string $family = null, bool $samples = false): array
    {
        $result = $this->transport->requestWithQuery('/v1/rag/corpora', [
            'samples' => $samples ? 'true' : 'false',
            'family' => $family,
        ]);

        return $result['corpora'] ?? [];
    }

    /**
     * Semantic search across the named platform corpora. Returns `hits`
     * sorted by cosine similarity and `returned_nothing` naming corpora that
     * produced none. `corpora` are names from corpora(), at most 8 per search.
     *
     * @param list<string> $corpora
     * @return array<string, mixed>
     */
    public function searchCorpora(string $query, array $corpora, int $topK = 8, float $minSimilarity = 0.0): array
    {
        if ($corpora === []) {
            throw new \InvalidArgumentException('rag: name at least one corpus — call corpora() to see what exists');
        }

        return $this->transport->request('POST', '/v1/rag/corpora/search', [
            'query' => $query,
            'corpora' => array_values($corpora),
            'top_k' => $topK,
            'min_similarity' => $minSimilarity,
        ]);
    }

    /**
     * Lists ingested documents, optionally within one collection.
     *
     * @return list<array<string, mixed>>
     */
    public function listDocuments(?string $collection = null): array
    {
        $result = $this->transport->requestWithQuery('/v1/rag/documents', [
            'collection' => $collection,
        ]);

        return $result['documents'] ?? [];
    }

    /**
     * Deletes one document and its chunks.
     *
     * @return array<string, mixed>
     */
    public function deleteDocument(string $documentId): array
    {
        return $this->transport->request('DELETE', '/v1/rag/documents/' . $documentId);
    }
}
