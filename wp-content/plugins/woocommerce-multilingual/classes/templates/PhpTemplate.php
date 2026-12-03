<?php

namespace WCML\Templates;

final class PhpTemplate {

	public static function render( string $template, array $model, array $folders ): string {
		return self::renderFile( self::locate( $template, $folders ), $model );
	}

	public static function locate( string $template, array $folders ): string {
		foreach ( $folders as $folder ) {
			$file = rtrim( $folder, '/\\' ) . DIRECTORY_SEPARATOR . ltrim( $template, '/\\' );

			if ( is_file( $file ) ) {
				return $file;
			}
		}

		throw new \RuntimeException( esc_html( sprintf( 'WCML: the template %s is not in %s.', $template, implode( ', ', $folders ) ) ) );
	}

	public static function renderFile( string $file, array $model ): string {
		$level = ob_get_level();
		ob_start();

		try {
			( static function ( string $wcml_template_file, array $wcml_template_model ) {
				extract( $wcml_template_model, EXTR_SKIP );
				include $wcml_template_file;
			} )( $file, $model );
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			throw $e;
		}

		return (string) ob_get_clean();
	}
}
