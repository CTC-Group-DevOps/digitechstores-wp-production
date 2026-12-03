<?php

use WCML\Multicurrency\CurrencySwitcher\CurrencySwitcherComponent;

#[\AllowDynamicProperties]
final class WCML_Currency_Switcher_Template {

	const TEMPLATE_FILENAME_LEGACY_TWIG = WCML_Currency_Switcher_Templates::TEMPLATE_FILENAME_LEGACY_TWIG;

	const FILENAME = self::TEMPLATE_FILENAME_LEGACY_TWIG;

	public static function get_formatted_price( $currency, $format ) {
		return CurrencySwitcherComponent::getFormattedPrice( (string) $currency, (string) $format );
	}
}
