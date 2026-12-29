<?php

namespace SalesRender\Components\Track;

use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use SalesRender\Helpers\RegisteredPluginTestCase;
use SalesRender\Plugin\Components\Db\Components\Connector;
use SalesRender\Plugin\Components\Logistic\LogisticStatus;
use SalesRender\Plugin\Components\Logistic\Waybill\Waybill;
use SalesRender\Plugin\Core\Logistic\Components\Track\Track;
use SalesRender\Plugin\Core\Logistic\Helpers\LogisticHelper;

class TrackIndexTest extends RegisteredPluginTestCase
{
    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();
        LogisticHelper::config(true);

        $this->track = new Track(
            Connector::getReference(),
            new Waybill(new \SalesRender\Plugin\Components\Logistic\Waybill\Track('123456'), 100),
            'shipping-index-test',
            'order-index-test'
        );
        $this->track->save();
    }

    public function testWithIndexDoesNotChangeHash(): void
    {
        $status = new LogisticStatus(LogisticStatus::DELIVERED, 'delivered', strtotime('-1 hour'));
        $indexed = $status->withIndex(7);

        $this->assertNull($status->getIndex());
        $this->assertSame(7, $indexed->getIndex());
        $this->assertSame($status->getHash(), $indexed->getHash());
    }

    public function testNotificationPayloadContainsIndex(): void
    {
        $this->track->addStatus(new LogisticStatus(LogisticStatus::REGISTERED, 'registered', strtotime('-2 hours')));

        $statuses = $this->track->getStatuses();
        $this->assertCount(1, $statuses);
        $this->assertSame(1, $statuses[0]->getIndex());
        $this->assertSame([$statuses[0]->getHash()], $this->track->getNotificationsHashes());

        $bodies = $this->getNotificationBodies();
        $this->assertCount(1, $bodies);

        $body = $bodies[0];
        $this->assertSame(1, $body['status']['index']);
        $this->assertSame(LogisticStatus::REGISTERED, $body['status']['code']);

        $last = $body['statuses'][count($body['statuses']) - 1];
        $this->assertSame(1, $last['index']);
    }

    public function testIndexIsMonotonicAcrossNotifications(): void
    {
        $this->track->addStatus(new LogisticStatus(LogisticStatus::REGISTERED, 'registered', strtotime('-3 hours')));
        $this->track->addStatus(new LogisticStatus(LogisticStatus::IN_TRANSIT, 'in transit', strtotime('-2 hours')));

        $statuses = $this->track->getStatuses();
        $this->assertSame([1, 2], array_map(fn(LogisticStatus $status) => $status->getIndex(), $statuses));
        $this->assertCount(2, $this->track->getNotificationsHashes());

        $bodies = $this->getNotificationBodies();
        $this->assertCount(2, $bodies);

        $this->assertSame(1, $bodies[0]['status']['index']);
        $this->assertSame(2, $bodies[1]['status']['index']);

        $indexesByCode = [];
        foreach ($bodies[1]['statuses'] as $status) {
            $indexesByCode[$status['code'] . ':' . $status['text']] = $status['index'];
        }
        $this->assertSame(1, $indexesByCode[LogisticStatus::REGISTERED . ':registered']);
        $this->assertSame(2, $indexesByCode[LogisticStatus::IN_TRANSIT . ':in transit']);
    }

    public function testIndexSurvivesReload(): void
    {
        $this->track->addStatus(new LogisticStatus(LogisticStatus::REGISTERED, 'registered', strtotime('-2 hours')));
        $this->track->addStatus(new LogisticStatus(LogisticStatus::IN_TRANSIT, 'in transit', strtotime('-1 hour')));
        $this->track->save();

        Track::freeUpMemory();
        /** @var Track $reloaded */
        $reloaded = Track::findById($this->track->getId());
        $this->assertNotNull($reloaded);

        $statuses = $reloaded->getStatuses();
        $this->assertSame([1, 2], array_map(fn(LogisticStatus $status) => $status->getIndex(), $statuses));

        $hashes = array_map(fn(LogisticStatus $status) => $status->getHash(), $statuses);
        $this->assertSame($reloaded->getNotificationsHashes(), $hashes);
    }

    public function testStatusesWithoutIndexAreReadAsNull(): void
    {
        $this->track->addStatus(new LogisticStatus(LogisticStatus::REGISTERED, 'registered', strtotime('-2 hours')));

        $legacy = [];
        foreach ($this->track->getStatuses() as $status) {
            $legacy[] = [
                'timestamp' => $status->getTimestamp(),
                'code' => $status->getCode(),
                'text' => $status->getText(),
                'office' => $status->getOffice(),
            ];
        }
        Connector::db()->update('tracks', ['statuses' => json_encode($legacy)], [
            'companyId' => Connector::getReference()->getCompanyId(),
            'pluginAlias' => Connector::getReference()->getAlias(),
            'pluginId' => Connector::getReference()->getId(),
            'id' => $this->track->getId(),
        ]);

        Track::freeUpMemory();
        /** @var Track $reloaded */
        $reloaded = Track::findById($this->track->getId());
        $this->assertNotNull($reloaded);
        foreach ($reloaded->getStatuses() as $status) {
            $this->assertNull($status->getIndex());
        }
    }

    private function getNotificationBodies(): array
    {
        $rows = Connector::db()->select('SpecialRequestTask', ['request'], [
            'ORDER' => ['createdAt' => 'ASC'],
        ]);

        $parser = new Parser(new JoseEncoder());
        $bodies = [];
        foreach ($rows as $row) {
            $requestData = json_decode($row['request'], true);
            $body = $parser->parse($requestData['body'])->claims()->get('body');
            if ($body['orderId'] === $this->track->getId()) {
                $bodies[] = $body;
            }
        }

        return $bodies;
    }
}
