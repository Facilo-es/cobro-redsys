<?php

namespace facilo\cobroredsys;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\commerce\elements\Order;
use craft\commerce\Plugin as Commerce;
use craft\commerce\services\Gateways;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterCpAlertsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\Cp;
use craft\helpers\Db;
use craft\services\Gc;
use craft\services\UserPermissions;
use craft\services\Utilities;
use craft\web\UrlManager;
use facilo\cobroredsys\Core\Kit\TestModeLock;
use facilo\cobroredsys\Craft\gateways\BizumGateway;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Craft\Settler;
use facilo\cobroredsys\Craft\stores\DbOperationStore;
use facilo\cobroredsys\Craft\utilities\Retention;
use facilo\cobroredsys\migrations\Install;
use facilo\cobroredsys\models\Settings;
use yii\base\Event;

/**
 * Cobro Redsys: card and Bizum payments for Craft Commerce through the shop's own Redsys terminal.
 *
 * @property-read DbOperationStore $operations
 * @property-read Settler $settler
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public const EDITION_LITE = 'lite';
    public const EDITION_PRO = 'pro';

    public const PERMISSION_MANAGE = 'cobroRedsys-manage';
    public const PERMISSION_TEST = 'cobroRedsys-testPayments';
    public const PERMISSION_DASHBOARD = 'cobroRedsys-dashboard';

    /** Payment records are kept as long as Spanish accounting law asks for invoices. */
    public const KEEP_YEARS = 6;

    public string $schemaVersion = '1.0.0';
    public bool $hasCpSection = true;

    public static function editions(): array
    {
        return [self::EDITION_LITE, self::EDITION_PRO];
    }

    public static function config(): array
    {
        return [
            'components' => [
                'operations' => DbOperationStore::class,
                'settler' => Settler::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();
        Craft::setAlias('@cobro-redsys', __DIR__);
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'facilo\\cobroredsys\\Craft\\console';
        } else {
            $this->controllerNamespace = 'facilo\\cobroredsys\\Craft\\controllers';
        }
        // Craft adds the request to logged warnings and redacts what its sensitive words match.
        // Redsys's signed fields stay out of the shop's logs.
        $security = Craft::$app->getSecurity();
        array_push($security->sensitiveKeywords, 'merchant parameters', 'ds signature');
        if (str_contains((string)($_SERVER['QUERY_STRING'] ?? ''), 'Ds_')) {
            // A signed return carries the fields in its address too.
            array_push($security->sensitiveKeywords, 'query string', 'request uri', 'unencoded url', 'http referer');
        }

        Event::on(Gateways::class, Gateways::EVENT_REGISTER_GATEWAY_TYPES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = RedsysGateway::class;
            $event->types[] = BizumGateway::class;
        });

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules['cobro-redsys/volver/<hash:[a-f0-9]{32}>'] = 'cobro-redsys/return/back';
            $event->rules['cobro-redsys/no-pagado/<hash:[a-f0-9]{32}>'] = 'cobro-redsys/return/not-paid';
            $event->rules['cobro-redsys/estado/<hash:[a-f0-9]{32}>'] = 'cobro-redsys/return/status';
        });

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules['cobro-redsys'] = 'cobro-redsys/cp/guide';
            $event->rules['cobro-redsys/cobros'] = 'cobro-redsys/cp/dashboard';
        });

        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function(RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => 'Cobro Redsys',
                'permissions' => [
                    self::PERMISSION_MANAGE => ['label' => Craft::t('cobro-redsys', 'Manage Cobro Redsys')],
                    self::PERMISSION_TEST => ['label' => Craft::t('cobro-redsys', 'Try Redsys payments in test mode on the live site')],
                    self::PERMISSION_DASHBOARD => ['label' => Craft::t('cobro-redsys', 'See the payments dashboard')],
                ],
            ];
        });

        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = Retention::class;
        });

        Event::on(Cp::class, Cp::EVENT_REGISTER_ALERTS, function(RegisterCpAlertsEvent $event) {
            foreach ($this->testGatewaysOnProduction() as $gateway) {
                $event->alerts[] = Craft::t('cobro-redsys', '{name} is in test mode on your live site. Customers can’t pay with it.', ['name' => $gateway->name])
                    . ' <a href="' . $gateway->getCpEditUrl() . '">' . Craft::t('cobro-redsys', 'Switch to live') . '</a>';
            }
        });

        Event::on(Gc::class, Gc::EVENT_RUN, function() {
            // Payment records are only cleared by the shop, from Utilities (F12). Rejected notices go after 90 days.
            Db::delete(Install::REJECTED, ['<', 'dateCreated', Db::prepareDateForDb((new \DateTime('now', new \DateTimeZone('UTC')))->modify('-90 days'))]);
        });

        Craft::$app->getView()->hook('cp.commerce.order.edit.details', function(array &$context) {
            $order = $context['order'] ?? null;
            if (!$order instanceof Order || !$order->id) {
                return '';
            }
            $operations = $this->operations->forOrder((int)$order->id);
            if ($operations === []) {
                return '';
            }

            return Craft::$app->getView()->renderTemplate('cobro-redsys/_receipt/panel', [
                'order' => $order,
                'operations' => $operations,
                'settler' => $this->settler,
                'pro' => $this->isPro(),
            ]);
        });
    }

    public function isPro(): bool
    {
        return $this->is(self::EDITION_PRO);
    }

    /** Lite runs one terminal: the first enabled Redsys gateway. Others stay hidden until Pro. */
    public function isLiteGateway(RedsysGateway $gateway): bool
    {
        foreach (Commerce::getInstance()->getGateways()->getAllCustomerEnabledGateways() as $candidate) {
            if ($candidate instanceof RedsysGateway) {
                return (int)$candidate->id === (int)$gateway->id;
            }
        }

        return false;
    }

    /** @return RedsysGateway[] */
    public function testGatewaysOnProduction(): array
    {
        $production = Craft::$app->env === 'production';
        $out = [];
        foreach (Commerce::getInstance()->getGateways()->getAllGateways() as $gateway) {
            if ($gateway instanceof RedsysGateway && TestModeLock::showBanner($gateway->getIsTestMode(), $production)) {
                $out[] = $gateway;
            }
        }

        return $out;
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Cobro Redsys';
        $item['subnav'] = [
            'guide' => ['label' => Craft::t('cobro-redsys', 'Setup'), 'url' => 'cobro-redsys'],
            'payments' => ['label' => Craft::t('cobro-redsys', 'Payments'), 'url' => 'cobro-redsys/cobros'],
        ];

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }
}
