<?php

declare(strict_types=1);

namespace App\AI\Provider;

/**
 * Sélectionne le moteur LLM actif selon `DEFAULT_LLM_PROVIDER` (environnement).
 *
 * Ajouter un nouveau provider (Claude, OpenAI, ...) : créer une classe implémentant
 * `LLMClientInterface`, la déclarer dans `config/services.yaml`, l'injecter ici et
 * ajouter une entrée dans le `match()` ci-dessous.
 */
final readonly class LLMClientFactory
{
    /**
     * @param  string  $providerName  Moteur LLM à utiliser (`DEFAULT_LLM_PROVIDER` — `ollama`, `lmstudio`, `gemini` ou `deepseek`)
     */
    public function __construct(
        private OllamaClient $ollamaClient,
        private LMStudioClient $lmStudioClient,
        private GeminiClient $geminiClient,
        private DeepSeekClient $deepSeekClient,
        private string $providerName,
    ) {
    }

    public function create(): LLMClientInterface
    {
        return match (strtolower($this->providerName)) {
            'ollama' => $this->ollamaClient,
            'lmstudio' => $this->lmStudioClient,
            'gemini' => $this->geminiClient,
            'deepseek' => $this->deepSeekClient,
            default => throw new \InvalidArgumentException(\sprintf(
                'Provider LLM inconnu : "%s". Valeurs supportées : "ollama", "lmstudio", "gemini", "deepseek".',
                $this->providerName,
            )),
        };
    }
}
