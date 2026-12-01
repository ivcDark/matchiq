<?php

namespace Tests\Unit;

use App\Support\Socialite\VkIdProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use PHPUnit\Framework\TestCase;

class VkIdProviderTest extends TestCase
{
    public function test_user_exchanges_code_with_pkce_and_device_id(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_in' => 3600])),
            new Response(200, [], json_encode(['user' => [
                'user_id' => '42',
                'first_name' => 'Иван',
                'last_name' => 'Петров',
                'email' => 'ivan@example.com',
                'avatar' => 'https://example.com/a.jpg',
            ]])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $session = new Store('test', new ArraySessionHandler(10));
        $session->put('state', 'state-value');
        $session->put('code_verifier', 'verifier-value');

        $request = Request::create('/auth/vk/callback', 'GET', [
            'code' => 'auth-code',
            'state' => 'state-value',
            'device_id' => 'dev-1',
        ]);
        $request->setLaravelSession($session);

        $provider = new VkIdProvider($request, '12345', 'secret', 'https://pickstat.ru/auth/vk/callback');
        $provider->setHttpClient(new Client(['handler' => $stack]));

        $user = $provider->user();

        $this->assertSame('42', $user->getId());
        $this->assertSame('Иван Петров', $user->getName());
        $this->assertSame('ivan@example.com', $user->getEmail());

        parse_str((string) $history[0]['request']->getBody(), $fields);
        $this->assertSame('https://id.vk.ru/oauth2/auth', (string) $history[0]['request']->getUri());
        $this->assertSame('auth-code', $fields['code']);
        $this->assertSame('verifier-value', $fields['code_verifier']);
        $this->assertSame('dev-1', $fields['device_id']);
        $this->assertSame('state-value', $fields['state']);
        $this->assertSame('12345', $fields['client_id']);
        $this->assertArrayNotHasKey('client_secret', $fields);
    }
}
