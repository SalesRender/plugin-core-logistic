<?php

namespace SalesRender\Plugin\Core\Logistic\Components;

use Psr\Http\Message\ResponseInterface;
use SalesRender\Plugin\Components\Batch\Batch;
use SalesRender\Plugin\Components\Batch\BatchHandlerInterface;
use SalesRender\Plugin\Components\Db\Helpers\UuidHelper;
use SalesRender\Plugin\Components\Guzzle\Guzzle;
use SalesRender\Plugin\Components\Logistic\Waybill\Waybill;
use SalesRender\Plugin\Core\Logistic\Components\Traits\BatchLockTrait;
use XAKEPEHOK\Path\Path;

abstract class BatchFulfillmentHandler implements BatchHandlerInterface
{
    use BatchLockTrait;

    public function __construct()
    {
        $this->lockId = UuidHelper::getUuid();
    }

    public function updateLogistic(Batch $batch, string $orderId, Waybill $waybill): ResponseInterface
    {
        $batch->getApiClient()::$lockId = $this->lockId;
        $inputToken = $batch->getToken();
        $uri = (new Path($inputToken->getBackendUri()))
            ->down('companies')
            ->down($inputToken->getCompanyId())
            ->down('CRM/plugin/logistic/fulfillment');

        return Guzzle::getInstance()->put(
            (string)$uri,
            [
                'headers' => [
                    'X-PLUGIN-TOKEN' => $inputToken->getOutputToken()->toString(),
                ],
                'json' => [
                    'lockId' => $this->lockId,
                    'orderId' => $orderId,
                    'waybill' => $waybill,
                ],
            ],
        );
    }
}