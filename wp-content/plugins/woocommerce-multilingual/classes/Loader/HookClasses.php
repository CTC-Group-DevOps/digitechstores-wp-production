<?php

namespace WCML\Loader;

use WCML\StandAlone\ActionFilterLoader;

class HookClasses {

	public static function all() {
		return [
			\WCML_xDomain_Data::class,
			'WCML_Privacy_Content_Factory',
			\WCML\RewriteRules\Hooks::class,
			\WCML\Email\Factory::class,
			\WCML\Endpoints\Factory::class,
			\WCML\Block\Convert\Hooks::class,
			\WCML\Block\Registration\Hooks::class,
			\WCML\CacheInvalidate\Hooks::class,
			\WCML\MO\Hooks::class,
			\WCML\Multicurrency\Shipping\ShippingHooksFactory::class,
			\WCML\Reviews\Backend\Hooks::class,
			\WCML\Reviews\Translations\Factory::class,
			\WCML\Tax\Strings\Hooks::class,
			\WCML\Fulfillments\ShippingProviders\Hooks::class,
			\WCML\AdminDashboard\Hooks::class,
			\WCML\AdminNotices\Review::class,
			\WCML\Multicurrency\UI\Factory::class,
			\WCML\Multicurrency\StripeConnect\Factory::class,
			\WCML\PaymentGateways\BlockHooksFactory::class,
			\WCML\PaymentGateways\Factory::class,
			\WCML\Permalinks\Factory::class,
			\WCML\Permalinks\TaxonomySlugTranslationActivator::class,
			\WCML\CLI\Hooks::class,
			\WCML\Reports\Hooks::class,
			\WCML_Reports::class,
			\WCML\Reports\Language\Factory::class,
			\WCML\Reports\Language\FilterFactory::class,
			\WCML\Reports\Products\Query::class,
			\WCML\MultiCurrency\GeolocationFrontendHooks::class,
			\WCML\MultiCurrency\GeolocationBackendHooks::class,
			\WCML\Reports\Categories\Query::class,
			\WCML\Reports\Orders\Hooks::class,
			\WCML\Multicurrency\Analytics\Factory::class,
			\WCML\Multicurrency\CostOfGoodsSold\Factory::class,
			\WCML\Setup\BeforeHooks::class,
			\WCML\AutomaticTranslation\VariationsTranslatedWithParentHooks::class,
			\WCML\Setup\CostEstimateContributorsFactory::class,
			\WCML\AdminNotices\CurrencySwitcherTwigTemplateReplaced::class,
			\WCML\AdminNotices\CurrencySwitcherTemplatesInUploads::class,
			\WCML\AdminNotices\DefaultCurrencyChanged::class,
			\WCML\AdminNotices\MultiCurrencyMissing::class,
			\WCML\AdminNotices\LegacySubscriptionsOnV9::class,
			\WCML\Products\Hooks::class,
			\WCML\Coupons\AdminRestrictionsHooks::class,
			\WCML\API\VendorAddon\Hooks::class,
			\WCML\Attributes\LookupTableFactory::class,
			\WCML\Attributes\LookupFiltersFactory::class,
			\WCML\Attributes\VisualTermSwatch::class,
			\WCML\HomeScreen\Factory::class,
			\WCML\Terms\Count\Hooks::class,
			\WCML\ProductFilters\TaxonomyHierarchyCache::class,
			\WCML\Rest\Store\HooksFactory::class,
			\WCML\Rest\Store\ShopperListsHooks::class,
			\WCML\Importer\Products::class,
			\WCML\COT\Hooks::class,
			\WCML\ProductCache\Hooks::class,
			\WCML\DisplayAsTranslated\FrontendHooksFactory::class,
			\WCML\User\Hooks::class,
			\WCML\Exporter\AllLanguagesHooks::class,
			\WCML\Exporter\AttributeHeadersHooks::class,
			\WCML\AdminNotices\ExportImport::class,
			\WCML\TranslationJob\Hooks::class,
			\WCML\TMDashboard\Hooks::class,
			\WCML\OrderItems\Hooks::class,
			\WCML\OrderItems\LineItem\ConsistentValuesHooks::class,
			\WCML\OrderItems\LineItem\AttributeTermNameHooks::class,
			\WCML\Multicurrency\WpQueryMcPrice\Factory::class,
			\WCML\Synchronization\Hooks::class,
			\WCML\Synchronization\ProtectSyncHashMeta::class,
			\WCML\Synchronization\PreferenceReapplyHooks::class,
			\WCML\Synchronization\ReservedStockHooks::class,
			\WCML\Entities\PerLanguage\Factory::class,
			\WCML\PostHog\Hooks::class,
			\WCML\WcEmailSettings\MultilingualHooks::class,
			\WCML\EditorScopedSync\HooksFactory::class,
			\WCML\Abilities\Hooks::class,
			\WCML\Bonded\EmbeddedBodyRendererFactory::class,
			\WCML\Entities\OneRecord\Factory::class,
			\WCML\MultiCurrency\ConfiguredAmounts\Factory::class,
			'WCML_Product_Image_Filter_Factory',
			'WCML_Product_Gallery_Filter_Factory',
			'WCML_Update_Product_Gallery_Translation_Factory',
			'WCML_Append_Gallery_To_Post_Media_Ids_Factory',
		];
	}

	public static function toLoad( $dependenciesMet ) {
		if ( $dependenciesMet ) {
			return self::all();
		}

		return array_values(
			array_filter(
				self::all(),
				function( $class ) {
					return is_subclass_of( $class, IDependenciesNotMetAction::class );
				}
			)
		);
	}

	public static function load( \WCML_Dependencies $dependencies, ActionFilterLoader $loader ) {
		$loader->load( self::toLoad( (bool) $dependencies->check() ) );
	}
}
