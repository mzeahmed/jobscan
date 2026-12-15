<?php

declare(strict_types=1);

namespace App\AI\Provider;

/**
 * Moteur d'analyse LLM Ollama, via son endpoint compatible OpenAI `/chat/completions`.
 *
 * Configuré via `jobscan.llm.ollama.base_url` et `jobscan.llm.ollama.model`.
 */
final class OllamaClient extends AbstractOpenAiCompatibleClient
{
    /** L'endpoint compatible OpenAI d'Ollama ignore `think` : sans ceci, un modèle « à réflexion » dépasse le délai. */
    #[\Override]
    protected function extraPayload(): array
    {
        return ['reasoning_effort' => 'none'];
    }
}
