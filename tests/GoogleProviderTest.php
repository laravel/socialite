<?php

namespace Laravel\Socialite\Tests;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use Illuminate\Http\Request;
use Laravel\Socialite\Tests\Fixtures\GoogleTestProviderStub;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User;
use Mockery as m;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class GoogleProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();

        m::close();
    }

    public function test_it_can_map_a_user_from_an_access_token()
    {
        $request = Request::create('/');

        $provider = new GoogleTestProviderStub($request, 'client_id', 'client_secret', 'redirect_uri');

        $provider->http = m::mock(Client::class);

        $provider->http->allows('get')->with('https://oauth2.googleapis.com/tokeninfo', [
            RequestOptions::QUERY => [
                'access_token' => 'fake-token',
            ],
        ])->andReturns(new Response(200, [], json_encode(['aud' => 'client_id'])));

        $provider->http->allows('get')->with('https://www.googleapis.com/oauth2/v3/userinfo', [
            RequestOptions::QUERY => [
                'prettyPrint' => 'false',
            ],
            RequestOptions::HEADERS => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer fake-token',
            ],
        ])->andReturns($response = m::mock(ResponseInterface::class));

        $response->allows('getBody')->andReturns(m::mock(StreamInterface::class));

        $user = $provider->userFromToken('fake-token');

        $this->assertInstanceOf(User::class, $user);
    }

    public function test_it_rejects_an_access_token_issued_to_another_client()
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['aud' => 'other_client_id', 'azp' => 'other_client_id'])),
            new Response(200, [], json_encode(['sub' => '123', 'email' => 'user@example.com'])),
        ]));
        $stack->push(Middleware::history($history));

        $provider = new GoogleProvider(Request::create('/'), 'client_id', 'client_secret', 'redirect_uri');
        $provider->setHttpClient(new Client(['handler' => $stack]));

        try {
            $provider->userFromToken('fake-token');
            $this->fail('The access token was accepted.');
        } catch (Exception $e) {
            $this->assertSame('Invalid access token audience.', $e->getMessage());
        }

        $this->assertCount(1, $history);
        $this->assertSame('https://oauth2.googleapis.com/tokeninfo?access_token=fake-token', (string) $history[0]['request']->getUri());
    }
}
