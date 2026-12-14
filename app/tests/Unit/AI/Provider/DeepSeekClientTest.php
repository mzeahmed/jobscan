<?php

declare(strict_types=1);

namespace App\Tests\Unit\AI\Provider;

use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use App\AI\Provider\DeepSeekClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class DeepSeekClientTest extends TestCase
{
    public function testSendsAuthenticatedRequestWithThinkingDisabled(): void
    {
        $response = new MockResponse((string) json_encode(['choices' => [['message' => ['content' => ' {"ok":true} ']]]]));
        $client = new DeepSeekClient(new MockHttpClient($response), new NullLogger(), 'secret-key', 'deepseek-flash');

        $this->assertSame('{"ok":true}', $client->analyze('system', 'user'));
        $this->assertSame('https://api.deepseek.com/chat/completions', $response->getRequestUrl());
        $this->assertContains('Authorization: Bearer secret-key', $response->getRequestOptions()['headers']);

        $body = json_decode((string) $response->getRequestOptions()['body'], true);
        $this->assertSame('deepseek-flash', $body['model']);
        $this->assertSame(['type' => 'disabled'], $body['thinking']);
        $this->assertArrayNotHasKey('think', $body);
    }

    public function testReturnsNullOnApiError(): void
    {
        $response = new MockResponse((string) json_encode(['error' => ['message' => 'Authentication Fails']]), ['http_code' => 401]);
        $client = new DeepSeekClient(new MockHttpClient($response), new NullLogger(), '', 'deepseek-flash');

        $this->assertNull($client->analyze('system', 'user'));
    }
}
