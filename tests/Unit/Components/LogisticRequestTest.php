<?php

namespace SalesRender\Components;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use SalesRender\Helpers\RegisteredPluginTestCase;
use SalesRender\Plugin\Components\Access\Token\InputTokenInterface;
use SalesRender\Plugin\Components\ApiClient\ApiFilterSortPaginate;
use SalesRender\Plugin\Components\Batch\Batch;
use SalesRender\Plugin\Components\Batch\Process\Process;
use SalesRender\Plugin\Components\Db\Components\Connector;
use SalesRender\Plugin\Components\Guzzle\Guzzle;
use SalesRender\Plugin\Components\Logistic\Waybill\Waybill;
use SalesRender\Plugin\Components\SpecialRequestDispatcher\Models\SpecialRequestTask;
use SalesRender\Plugin\Core\Logistic\Components\BatchFulfillmentHandler;
use SalesRender\Plugin\Core\Logistic\Components\BatchShippingHandler;
use SalesRender\Plugin\Core\Logistic\Components\Binding\Binding;
use SalesRender\Plugin\Core\Logistic\Components\Binding\BindingPair;

final class LogisticRequestTest extends RegisteredPluginTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBatchRequestsUseTokenEndpointAndSerializedJwt(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(201, [], '{"shippingId":42}'),
            new Response(202),
            new Response(202),
            new Response(200),
        ]));
        $stack->push(Middleware::history($history));
        Guzzle::getInstance(['handler' => $stack]);

        $jwt = $this->createStub(UnencryptedToken::class);
        $jwt->method('toString')->willReturn('test-output-token');
        $token = $this->createStub(InputTokenInterface::class);
        $token->method('getId')->willReturn('test-process');
        $token->method('getBackendUri')->willReturn('https://cluster.example.test/');
        $token->method('getCompanyId')->willReturn('1');
        $token->method('getOutputToken')->willReturn($jwt);
        $batch = new Batch($token, new ApiFilterSortPaginate([], null, 100), 'ru_RU');
        $process = new Process(Connector::getReference(), 'test-process');

        $shipping = new class extends BatchShippingHandler {
            public function __invoke(Process $process, Batch $batch): void
            {
                $id = (string) $this->createShipping($batch);
                $this->addOrders($batch, $id, [['id' => '7']]);
                $this->markAsExported($batch, $id, 1);
            }
        };
        $shipping($process, $batch);

        $fulfillment = new class extends BatchFulfillmentHandler {
            public function __invoke(Process $process, Batch $batch): void
            {
                $this->updateLogistic($batch, '7', new Waybill());
            }
        };
        $fulfillment($process, $batch);

        $base = 'https://cluster.example.test/companies/1/CRM/plugin/logistic/';
        $requests = array_column($history, 'request');
        self::assertSame([
            'POST ' . $base . 'shipping',
            'PATCH ' . $base . 'shipping/42/orders',
            'POST ' . $base . 'shipping/42/status/exported',
            'PUT ' . $base . 'fulfillment',
        ], array_map(static fn($request) => $request->getMethod() . ' ' . $request->getUri(), $requests));
        foreach ([0, 3] as $index) {
            self::assertSame('test-output-token', $requests[$index]->getHeaderLine('X-PLUGIN-TOKEN'));
        }
        $payload = json_decode((string) $requests[1]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $body = (new Parser(new JoseEncoder()))->parse($payload['request'])->claims()->get('body');
        self::assertSame('42', $body['shippingId']);
        self::assertSame([['id' => '7']], $body['orders']);
    }

    public function testStockSyncQueuesSerializedBalances(): void
    {
        $binding = new Binding();
        $binding->setPair(new BindingPair(5, 2, 'sku', ['warehouse' => 7]));
        $binding->sync();

        $tasks = SpecialRequestTask::findByCondition([]);
        self::assertCount(1, $tasks);
        $request = reset($tasks)->getRequest();
        self::assertSame('PUT', $request->getMethod());
        self::assertSame('https://cluster.example.test/companies/1/CRM/plugin/logistic/fulfillment/stock', $request->getUri());
        $token = (new Parser(new JoseEncoder()))->parse($request->getBody());
        self::assertSame(['5_2' => ['warehouse' => 7]], $token->claims()->get('body'));
    }
}
