<?php

namespace WCML\Utilities;

class RequestValue {

	public static function isOneOf( $value, array $allowed ): bool {
		return is_string( $value ) && in_array( $value, $allowed, true );
	}
}
