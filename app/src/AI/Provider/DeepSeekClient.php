<?php

declare(strict_types=1);

namespace App\AI\Provider;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Moteur d'analyse LLM DeepSeek (service distant, API compatible OpenAI `/chat/completions`).
 *
 * @see https://api-docs.deepseek.com/
 */
final class DeepSeekClient extends AbstractOpenAiCompatibleClient
{
    private const string API_BASE = 'https://api.deepseek.com';

    /**
     * @param  string  $apiKey  Clé d'API DeepSeek (config `jobscan.llm.deepseek.api_key`)
     * @param  string  $model  Identifiant du modèle à utiliser (config `jobscan.llm.deepseek.model`)
     */
    public function __construct(HttpClientInterface $httpClient, LoggerInterface $logger, string $apiKey, string $model)
    {
        parent::__construct($httpClient, $logger, self::API_BASE, $model, $apiKey);
    }

    /** Le raisonnement, actif par défaut, consommerait `max_tokens` et ignorerait la température. */
    #[\Override]
    protected function extraPayload(): array
    {
        return ['thinking' => ['type' => 'disabled']];
    }
}
