<?php
/**
 * Created for plugin-core-logistic
 * Date: 30.11.2020
 * @author Timur Kasumov (XAKEPEHOK)
 */

use Medoo\Medoo;
use SalesRender\Plugin\Components\Batch\BatchContainer;
use SalesRender\Plugin\Components\Db\Components\Connector;
use SalesRender\Plugin\Components\Form\Autocomplete\AutocompleteRegistry;
use SalesRender\Plugin\Components\Form\TableView\TablePreviewRegistry;
use SalesRender\Plugin\Components\Info\Developer;
use SalesRender\Plugin\Components\Info\Info;
use SalesRender\Plugin\Components\Info\PluginType;
use SalesRender\Plugin\Components\Purpose\LogisticPluginClass;
use SalesRender\Plugin\Components\Purpose\PluginEntity;
use SalesRender\Plugin\Components\Settings\Settings;
use SalesRender\Plugin\Components\Translations\Translator;
use SalesRender\Plugin\Core\Actions\Upload\LocalUploadAction;
use SalesRender\Plugin\Core\Actions\Upload\UploadersContainer;
use SalesRender\Plugin\Core\Logistic\Components\Actions\Shipping\ShippingContainer;
use SalesRender\Plugin\Core\Logistic\Components\Fulfillment\FulfillmentContainer;
use SalesRender\Plugin\Core\Logistic\Components\Waybill\WaybillContainer;
use SalesRender\Plugin\Core\Logistic\Helpers\LogisticHelper;
use YourVendor\Plugin\Logistic\YourProvider\Actions\CancelAction;
use YourVendor\Plugin\Logistic\YourProvider\Actions\RemoveOrdersAction;
use YourVendor\Plugin\Logistic\YourProvider\Batch\Batch_1;
use YourVendor\Plugin\Logistic\YourProvider\Batch\BatchFulfillmentHandler;
use YourVendor\Plugin\Logistic\YourProvider\Batch\BatchShippingHandler;
use YourVendor\Plugin\Logistic\YourProvider\Fulfillment\BindingHandler;
use YourVendor\Plugin\Logistic\YourProvider\Fulfillment\RemoveHandler;
use YourVendor\Plugin\Logistic\YourProvider\Fulfillment\SyncHandler;
use YourVendor\Plugin\Logistic\YourProvider\Settings\SettingsForm;
use YourVendor\Plugin\Logistic\YourProvider\Waybill\WaybillForm;
use YourVendor\Plugin\Logistic\YourProvider\Waybill\WaybillHandler;

// Replace YourVendor classes with your plugin's forms and handlers for the selected mode.
# 1. Configure DB (the SQLite file and its parent directory must be writable)
Connector::config(new Medoo([
    'type' => 'sqlite',
    'database' => __DIR__ . '/db/database.db',
]));

# 2. Set plugin default language
Translator::config('ru_RU');

# 3. Configure permitted file extensions and maximum sizes in bytes.
UploadersContainer::addDefaultUploader(new LocalUploadAction([
    'jpg' => 100 * 1024,       //Max 100 KB for *.jpg file
    'zip' => 10 * 1024 * 1024, //Max 10 MB for *.zip archive
]));

# 4. Use CLASS_FULFILLMENT instead of CLASS_DELIVERY for a fulfillment plugin.
Info::config(
    new PluginType(PluginType::LOGISTIC),
    fn() => Translator::get('info', 'Plugin name'),
    fn() => Translator::get('info', 'Plugin markdown description'),
    [
        "class" => LogisticPluginClass::CLASS_DELIVERY,
        "entity" => PluginEntity::ENTITY_ORDER,
        "country" => "RU",
        "codename" => "SR_LOGISTIC_YOUR_PROVIDER",
        "geocoder" => false,
    ],
    new Developer(
        'Your (company) name',
        'support.for.plugin@example.com',
        'example.com',
    )
);

# 5. Configure settings form
Settings::setForm(fn() => new SettingsForm());

# 6. Configure form autocompletes if needed
AutocompleteRegistry::config(function (string $name) {
//    switch ($name) {
//        case 'status': return new StatusAutocomplete();
//        case 'user': return new UserAutocomplete();
//        default: return null;
//    }
});

# 7. Configure table previews if needed
TablePreviewRegistry::config(function (string $name) {
//    switch ($name) {
//        case 'excel': return new ExcelTablePreview();
//        case 'calc': return new CalcTablePreview();
//        default: return null;
//    }
});

# 8. Configure batch forms and handler
BatchContainer::config(
    static fn(int $number) => $number === 1 ? new Batch_1() : null,
    LogisticHelper::isFulfillment() ? new BatchFulfillmentHandler() : new BatchShippingHandler()
);

# 9. Configure waybill form and handler
WaybillContainer::config(
    fn() => new WaybillForm(),
    new WaybillHandler()
);

# 10. Register only the handlers for the selected mode
if (LogisticHelper::isFulfillment()) {
    FulfillmentContainer::config(new BindingHandler(), new SyncHandler(), new RemoveHandler());
} else {
    ShippingContainer::config(new CancelAction(), new RemoveOrdersAction());
}
