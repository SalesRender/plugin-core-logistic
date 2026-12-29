<?php

namespace SalesRender\Helpers;

use Medoo\Medoo;
use SalesRender\Plugin\Components\Access\Registration\Registration;
use SalesRender\Plugin\Components\Db\Commands\CreateTablesCommand;
use SalesRender\Plugin\Components\Db\Components\Connector;
use SalesRender\Plugin\Components\Db\Components\PluginReference;
use SalesRender\Plugin\Components\Info\Developer;
use SalesRender\Plugin\Components\Info\Info;
use SalesRender\Plugin\Components\Info\PluginType;
use SalesRender\Plugin\Components\Purpose\LogisticPluginClass;
use Symfony\Component\Console\Tester\CommandTester;

abstract class RegisteredPluginTestCase extends LogisticTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Registration::freeUpMemory();
        Connector::config(new Medoo(['type' => 'sqlite', 'database' => ':memory:']));
        Connector::setReference(new PluginReference('1', 'logistic', '1'));
        (new CommandTester(new CreateTablesCommand()))->execute([]);

        Info::config(
            new PluginType(PluginType::LOGISTIC),
            'Test plugin',
            'Test plugin description',
            ['class' => LogisticPluginClass::CLASS_DELIVERY],
            new Developer('Test', 'test@example.com', 'example.com')
        );

        Connector::db()->insert(Registration::tableName(), [
            'id' => '1',
            'companyId' => '1',
            'pluginAlias' => 'logistic',
            'pluginId' => '1',
            'registeredAt' => time(),
            'HPT' => bin2hex(random_bytes(32)),
            'clusterUri' => 'https://cluster.example.test/',
            'country' => 'RU',
            'currency' => 'RUB',
        ]);
    }
}
