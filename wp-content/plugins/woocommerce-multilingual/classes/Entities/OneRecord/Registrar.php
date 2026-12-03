<?php

namespace WCML\Entities\OneRecord;

class Registrar implements \IWPML_Action {

	const REGISTERED_OPTIONS = 'wcml_option_packages_registered';

	private $rows;

	public function __construct( array $rows ) {
		$this->rows = $rows;
	}

	public function add_hooks() {
		add_action( 'wp_insert_post', [ $this, 'onInsertPost' ], 100, 3 );
		add_action( 'wpml_register_string_packages', [ $this, 'registerAll' ] );

		$hasOptionRow = false;
		foreach ( $this->rows as $row ) {
			if ( Declarations::STORAGE_OPTION !== $row['storage']['kind'] ) {
				continue;
			}

			$hasOptionRow = true;
			add_action( 'add_option_' . $row['storage']['name'], [ $this, 'onAddOption' ], 10, 2 );
			add_action( 'update_option_' . $row['storage']['name'], [ $this, 'onUpdateOption' ], 10, 3 );
		}

		if ( $hasOptionRow ) {
			add_action( 'init', [ $this, 'registerStoredOptions' ] );
		}
	}

	public function onAddOption( $option, $value ) {
		$row = $this->optionRowFor( $option );
		if ( $row ) {
			$this->registerOption( $row, $value );
		}
	}

	public function onUpdateOption( $oldValue, $value, $option ) {
		$row = $this->optionRowFor( $option );
		if ( $row ) {
			$this->registerOption( $row, $value );
		}
	}

	public function registerStoredOptions() {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}

		$registered = get_option( self::REGISTERED_OPTIONS, [] );
		$registered = is_array( $registered ) ? $registered : [];
		$remembered = $registered;

		foreach ( $this->rows as $row ) {
			$name = $row['storage']['name'];
			if (
				Declarations::STORAGE_OPTION !== $row['storage']['kind']
				|| in_array( $name, $registered, true )
				|| ! Declarations::isActive( $row )
			) {
				continue;
			}

			$value = get_option( $name );
			if ( ! is_array( $value ) || ! $value ) {
				continue;
			}

			$package = apply_filters( 'wpml_st_get_string_package', null, self::optionPackage( $row ) );
			if ( ! is_object( $package ) || ! method_exists( $package, 'get_package_strings' ) || ! $package->get_package_strings() ) {
				$this->registerOption( $row, $value );
			}

			$registered[] = $name;
		}

		if ( $registered !== $remembered ) {
			update_option( self::REGISTERED_OPTIONS, $registered, true );
		}
	}

	public function onInsertPost( $postId, $post, $update = null ) {
		if ( ! is_object( $post ) || ! property_exists( $post, 'post_type' ) ) {
			return;
		}

		$row = $this->rowFor( $post->post_type );
		if (
			! $row
			|| 'auto-draft' === $post->post_status
			|| wp_is_post_revision( (int) $postId )
			|| wp_is_post_autosave( (int) $postId )
		) {
			return;
		}

		$this->register( $post, $row );
	}

	public function registerAll() {
		foreach ( $this->rows as $row ) {
			if ( ! Declarations::isActive( $row ) ) {
				continue;
			}

			if ( Declarations::STORAGE_OPTION === $row['storage']['kind'] ) {
				$this->registerOption( $row, get_option( $row['storage']['name'] ) );
				continue;
			}

			$posts = get_posts(
				[
					'post_type'        => $row['storage']['name'],
					'post_status'      => 'any',
					'posts_per_page'   => -1,
					'suppress_filters' => true,
				]
			);

			foreach ( $posts as $post ) {
				$this->register( $post, $row );
			}
		}
	}

	public function registerPostId( $postId ) {
		$post = get_post( (int) $postId );
		if ( ! $post ) {
			return false;
		}

		$row = $this->rowFor( $post->post_type );
		if ( ! $row ) {
			return false;
		}

		$this->register( $post, $row );

		return true;
	}

	public static function package( $post, array $row ): array {
		$id = (int) $post->ID;

		return [
			'kind'      => $row['label'],
			'kind_slug' => $row['id'],
			'name'      => (string) $id,
			'title'     => (string) $post->post_title,
			'edit_link' => (string) get_edit_post_link( $id, 'raw' ),
			'view_link' => '',
			'post_id'   => $id,
			'owner'     => [
				'type' => 'post',
				'id'   => $id,
			],
		];
	}

	public static function strings( $post, array $row ): array {
		$strings = [];

		foreach ( $row['texts'] as $text ) {
			$source = $text['source'];

			if ( Declarations::SOURCE_POST_FIELD === $source['kind'] ) {
				$field = $source['field'];
				$value = isset( $post->{$field} ) ? $post->{$field} : null;
				if ( is_string( $value ) && '' !== $value ) {
					$strings[ $text['name'] ] = [
						'name'  => $text['name'],
						'value' => $value,
						'title' => $text['title'],
						'type'  => $text['type'],
					];
				}
			} elseif ( Declarations::SOURCE_META_MAP === $source['kind'] ) {
				$map = get_post_meta( (int) $post->ID, $source['key'], true );
				if ( ! is_array( $map ) ) {
					continue;
				}

				foreach ( $map as $key => $value ) {
					if ( ! is_string( $value ) || '' === $value ) {
						continue;
					}

					$name             = $text['name'] . ':' . $key;
					$strings[ $name ] = [
						'name'  => $name,
						'value' => $value,
						'title' => sprintf( $text['title'], self::keyLabel( (string) $key ) ),
						'type'  => $text['type'],
					];
				}
			}
		}

		return $strings;
	}

	public static function optionPackage( array $row ): array {
		return [
			'kind'      => $row['label'],
			'kind_slug' => $row['id'],
			'name'      => $row['storage']['name'],
			'title'     => $row['title'],
			'edit_link' => (string) admin_url( $row['edit_link'] ),
		];
	}

	public static function optionStrings( array $row, $value ): array {
		$strings = [];
		if ( ! is_array( $value ) ) {
			return $strings;
		}

		foreach ( $row['texts'] as $text ) {
			if ( Declarations::SOURCE_OPTION_MAP !== $text['source']['kind'] ) {
				continue;
			}

			foreach ( $value as $key => $string ) {
				if ( ! is_string( $string ) || '' === $string ) {
					continue;
				}

				$name             = (string) $key;
				$strings[ $name ] = [
					'name'  => $name,
					'value' => $string,
					'title' => sprintf( $text['title'], self::keyLabel( $name ) ),
					'type'  => $text['type'],
				];
			}
		}

		return $strings;
	}

	public static function keyLabel( $key ): string {
		$key = (string) preg_replace( '/^WC_Memberships_/', '', $key );
		$key = (string) preg_replace( '/_Email$/', '', $key );

		return ucwords( str_replace( '_', ' ', $key ) );
	}

	private function register( $post, array $row ) {
		$package = self::package( $post, $row );

		Display::suspend(
			function () use ( $post, $row, $package ) {
				$strings = self::strings( $post, $row );

				do_action( 'wpml_start_string_package_registration', $package );

				foreach ( $strings as $string ) {
					do_action( 'wpml_register_string', $string['value'], $string['name'], $package, $string['title'], $string['type'] );
				}

				do_action( 'wpml_delete_unused_package_strings', $package );
			}
		);
	}

	private function registerOption( array $row, $value ) {
		$package = self::optionPackage( $row );
		$strings = self::optionStrings( $row, $value );

		do_action( 'wpml_start_string_package_registration', $package );

		foreach ( $strings as $string ) {
			do_action( 'wpml_register_string', $string['value'], $string['name'], $package, $string['title'], $string['type'] );
		}

		do_action( 'wpml_delete_unused_package_strings', $package );
	}

	private function optionRowFor( $option ) {
		foreach ( $this->rows as $row ) {
			if (
				Declarations::STORAGE_OPTION === $row['storage']['kind']
				&& $option === $row['storage']['name']
				&& Declarations::isActive( $row )
			) {
				return $row;
			}
		}

		return null;
	}

	private function rowFor( $postType ) {
		foreach ( $this->rows as $row ) {
			if (
				Declarations::STORAGE_POST_TYPE === $row['storage']['kind']
				&& $postType === $row['storage']['name']
				&& Declarations::isActive( $row )
			) {
				return $row;
			}
		}

		return null;
	}
}
