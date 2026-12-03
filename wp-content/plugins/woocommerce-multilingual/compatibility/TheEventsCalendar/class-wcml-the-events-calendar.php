<?php

class WCML_The_Events_Calendar implements \IWPML_Action {

	const LINKED_POST_TYPES = [
		'_EventVenueID'     => 'tribe_venue',
		'_EventOrganizerID' => 'tribe_organizer',
	];

	private $sitepress;

	private $woocommerce_wpml;

	private $job_helper;

	public function __construct( $sitepress, $woocommerce_wpml, $job_helper ) {
		$this->sitepress        = $sitepress;
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->job_helper       = $job_helper;
	}

	public function add_hooks() {
		add_action( 'tribe_tickets_ticket_add', [ $this, 'set_ticket_language_from_post' ], 10, 2 );

		add_action( 'save_post', [ $this, 'synchronize_event_for_ticket' ], 20, 3 );

		add_action( 'wpml_pb_shortcode_content_for_translation', [ $this, 'maybe_mark_event_as_needs_update' ], 100, 2 );

		add_filter( 'wpml_tm_translation_job_data', [ $this, 'append_RSVP_tickets_to_translation_job' ], 10, 2 );
		add_action( 'wpml_pro_translation_completed', [ $this, 'save_RSVP_tickets_translations' ], 10, 3 );

		add_filter( 'wpml_tm_translation_job_data', [ $this, 'append_woo_tickets_to_translation_job' ], 10, 2 );
		add_action( 'wpml_pro_translation_completed', [ $this, 'save_woo_tickets_translations' ], 10, 3 );

		add_filter( 'wpml_sync_custom_fields_batch_writer_enabled', [ $this, 'scope_linked_post_id_copy' ], 10, 3 );
		add_action( 'wpml_after_copy_custom_field', [ $this, 'translate_linked_post_ids_after_copy' ], 10, 3 );
		add_filter( 'wpml_sync_custom_fields_batch_writer_is_safe_callback', [ $this, 'is_batch_writer_callback_safe' ], 10, 3 );

		if ( is_admin() ) {
			add_action( 'admin_footer', [ $this, 'pre_select_translated_venue' ], 1000 );
		} else {
			add_action( 'event_tickets_rsvp_tickets_generated', [ $this, 'sync_rsvp_fields_on_attendee_created' ], 10, 3 );
			add_filter( 'tribe_get_organizer_ids', [ $this, 'get_translated_organizer_ids' ], 10, 2 );
		}
	}

	public function set_ticket_language_from_post( $postId, $ticket ) {
		if ( empty( $ticket->ID ) ) {
			return;
		}

		$ticketPostType = get_post_type( $ticket->ID );

		if ( ! $ticketPostType || ! $this->sitepress->is_translated_post_type( $ticketPostType ) ) {
			return;
		}

		$postLanguage = $this->sitepress->get_language_for_element( $postId, 'post_' . get_post_type( $postId ) );
		$elementType  = 'post_' . $ticketPostType;

		if ( ! $postLanguage || $this->sitepress->get_language_for_element( $ticket->ID, $elementType ) === $postLanguage ) {
			return;
		}

		$trid = $this->sitepress->get_element_trid( $ticket->ID, $elementType );

		if ( $trid && count( $this->sitepress->get_element_translations( $trid, $elementType ) ) > 1 ) {
			return;
		}

		$this->sitepress->set_element_language_details( $ticket->ID, $elementType, $trid ?: null, $postLanguage );
	}

	public function synchronize_event_for_ticket( $post_id, $post, $update ) {
		if ( 'product' === $post->post_type ) {
			if ( ! $this->woocommerce_wpml->products->is_original_product( $post_id ) ) {
				$original_product_id = apply_filters( 'wpml_object_id', $post_id, 'product', false, $this->sitepress->get_default_language() );
				if ( $original_product_id ) {
					$original_event_id = get_post_meta( $original_product_id, '_tribe_wooticket_for_event', true );
					if ( $original_event_id ) {
						$event_id = apply_filters( 'wpml_object_id', $original_event_id, 'tribe_events', false );
						if ( $event_id ) {
							update_post_meta( $post_id, '_tribe_wooticket_for_event', $event_id );
						}
					}
				}
			}
		}
	}

	public function maybe_mark_event_as_needs_update( $content, $post_id ) {
		$post = get_post( $post_id );

		if ( 'tribe_events' === $post->post_type ) {
			if ( $post_id == $this->sitepress->get_original_element_id( $post_id, 'post_tribe_events' ) ) {
				$tickets     = [];
				$ticket_meta = [];

				if ( class_exists( 'Tribe__Tickets__RSVP' ) ) {
					$ticket_ids = Tribe__Tickets__RSVP::get_instance()->get_tickets_ids( $post_id );
					foreach ( $ticket_ids as $ticket_id ) {
						$ticket        = Tribe__Tickets__RSVP::get_instance()->get_ticket( $post_id, $ticket_id );
						$tickets[]     = $ticket->name . '|#|' . $ticket->description;
						$ticket_meta[] = get_post_meta( $ticket_id, '_tribe_tickets_meta', true );
					}
				}

				if ( class_exists( 'Tribe__Tickets_Plus__Commerce__WooCommerce__Main' ) ) {
					$ticket_ids = Tribe__Tickets_Plus__Commerce__WooCommerce__Main::get_instance()->get_tickets_ids( $post->ID );
					foreach ( $ticket_ids as $ticket_id ) {
						$ticket        = Tribe__Tickets_Plus__Commerce__WooCommerce__Main::get_instance()->get_ticket( $post_id, $ticket_id );
						$tickets[]     = $ticket->name . '|#|' . $ticket->description;
						$ticket_meta[] = get_post_meta( $ticket_id, '_tribe_tickets_meta', true );
					}
				}

				$content .= md5( serialize( $tickets ) );
				$content .= md5( serialize( $ticket_meta ) );
			}
		}

		return $content;
	}

	public function append_RSVP_tickets_to_translation_job( $package, $post ) {

		if ( 'tribe_events' === $post->post_type && class_exists( 'Tribe__Tickets__RSVP' ) ) {

			$ticket_lang = $this->sitepress->get_language_for_element( $post->ID, 'post_tribe_events' );
			$this->sitepress->switch_lang( $ticket_lang );

			try {
				$ticket_ids = Tribe__Tickets__RSVP::get_instance()->get_tickets_ids( $post->ID );
			} finally {
				$this->sitepress->switch_lang();
			}

			if ( $ticket_ids ) {
				foreach ( $ticket_ids as $ticket_id ) {

					$ticket_post        = get_post( $ticket_id );
					$original_ticket_id = $this->sitepress->get_original_element_id( $ticket_id, 'post_tribe_rsvp_tickets' );

					if ( ! empty( $ticket_post->post_title ) ) {
						$package['contents'][ 'rsvp_tickets_' . $original_ticket_id . '_title' ] = [
							'translate' => 1,
							'data'      => $this->job_helper->encode_field_data( $ticket_post->post_title ),
							'format'    => 'base64',
						];
					}
					if ( ! empty( $ticket_post->post_excerpt ) ) {
						$package['contents'][ 'rsvp_tickets_' . $original_ticket_id . '_excerpt' ] = [
							'translate' => 1,
							'data'      => $this->job_helper->encode_field_data( $ticket_post->post_excerpt ),
							'format'    => 'base64',
						];
					}

					$package = $this->append_tickets_meta( $package, $ticket_id, $original_ticket_id );

				}
			}
		}

		return $package;
	}

	public function save_RSVP_tickets_translations( $post_id, $data, $job ) {

		$translations = [];

		foreach ( $data as $key => $value ) {

			if ( preg_match( '/rsvp_tickets_([0-9]+)_title/', $key, $matches ) ) {
				$rsvp_post_id = $matches[1];
				if ( 'on' === $value['finished'] ) {
					$translations[ $rsvp_post_id ]['post_title'] = $value['data'];
				}
			} elseif ( preg_match( '/rsvp_tickets_([0-9]+)_excerpt/', $key, $matches ) ) {
				$rsvp_post_id = $matches[1];
				if ( 'on' === $value['finished'] ) {
					$translations[ $rsvp_post_id ]['post_excerpt'] = $value['data'];
				}
			}
		}

		foreach ( $translations as $rsvp_post_id => $translation ) {

			$rsvp_event_id = (int) get_post_meta( $rsvp_post_id, '_tribe_rsvp_for_event', true );
			if ( ! in_array( $rsvp_event_id, [ (int) $job->original_doc_id ], true ) ) {
				continue;
			}

			$translated_rsvp_post_id = apply_filters( 'wpml_object_id', $rsvp_post_id, 'tribe_rsvp_tickets', false, $job->language_code );

			$postarr = [
				'post_type'    => 'tribe_rsvp_tickets',
				'post_status'  => 'publish',
				'post_title'   => $translation['post_title'],
				'post_excerpt' => $translation['post_excerpt'],
				'post_name'    => sanitize_title_with_dashes( $translation['post_title'] ),
			];

			if ( $translated_rsvp_post_id && $translated_rsvp_post_id != $rsvp_post_id ) {
				global $wpml_post_translations;
				$postarr['ID'] = $translated_rsvp_post_id;
				remove_action( 'save_post', [ $wpml_post_translations, 'save_post_actions' ], 100 );
				wp_update_post( $postarr );
				add_action( 'save_post', [ $wpml_post_translations, 'save_post_actions' ], 100 );

			} else {
				$translated_rsvp_post_id = wp_insert_post( $postarr );
				$trid                    = $this->sitepress->get_element_trid( $rsvp_post_id, 'post_tribe_rsvp_tickets' );
				$this->sitepress->set_element_language_details( $translated_rsvp_post_id, 'post_tribe_rsvp_tickets', $trid, $job->language_code );
			}

			$event_id = get_post_meta( $rsvp_post_id, '_tribe_rsvp_for_event', true );

			$translated_event_id = apply_filters( 'wpml_object_id', $event_id, 'tribe_events', false, $job->language_code );
			update_post_meta( $translated_rsvp_post_id, '_tribe_rsvp_for_event', $translated_event_id );

			$this->sync_custom_fields( $rsvp_post_id, $translated_rsvp_post_id );

			$this->save_ticket_meta_translations( $rsvp_post_id, $translated_rsvp_post_id, $data );

		}
	}

	public function append_woo_tickets_to_translation_job( $package, $post ) {

		if ( 'tribe_events' === $post->post_type && class_exists( 'Tribe__Tickets_Plus__Commerce__WooCommerce__Main' ) ) {

			$ticket_lang = $this->sitepress->get_language_for_element( $post->ID, 'post_tribe_events' );
			$this->sitepress->switch_lang( $ticket_lang );

			try {
				$ticket_ids = Tribe__Tickets_Plus__Commerce__WooCommerce__Main::get_instance()->get_tickets_ids( $post->ID );
			} finally {
				$this->sitepress->switch_lang();
			}

			if ( $ticket_ids ) {
				foreach ( $ticket_ids as $ticket_id ) {

					$ticket_post        = get_post( $ticket_id );
					$original_ticket_id = $this->sitepress->get_original_element_id( $ticket_id, 'post_product' );

					if ( ! empty( $ticket_post->post_title ) ) {
						$package['contents'][ 'woo_tickets_' . $original_ticket_id . '_title' ] = [
							'translate' => 1,
							'data'      => $this->job_helper->encode_field_data( $ticket_post->post_title ),
							'format'    => 'base64',
						];
					}
					if ( ! empty( $ticket_post->post_excerpt ) ) {
						$package['contents'][ 'woo_tickets_' . $original_ticket_id . '_excerpt' ] = [
							'translate' => 1,
							'data'      => $this->job_helper->encode_field_data( $ticket_post->post_excerpt ),
							'format'    => 'base64',
						];
					}

					$package = $this->append_tickets_meta( $package, $ticket_id, $original_ticket_id );

				}
			}
		}

		return $package;
	}

	public function save_woo_tickets_translations( $post_id, $data, $job ) {
		global $wpml_post_translations;

		$translations = [];

		foreach ( $data as $key => $value ) {

			if ( preg_match( '/woo_tickets_([0-9]+)_title/', $key, $matches ) ) {
				$ticket_post_id = $matches[1];
				if ( 'on' === $value['finished'] ) {
					$translations[ $ticket_post_id ]['post_title'] = $value['data'];
				}
			} elseif ( preg_match( '/woo_tickets_([0-9]+)_excerpt/', $key, $matches ) ) {
				$ticket_post_id = $matches[1];
				if ( 'on' === $value['finished'] ) {
					$translations[ $ticket_post_id ]['post_excerpt'] = $value['data'];
				}
			}
		}

		foreach ( $translations as $ticket_post_id => $translation ) {
			$woo_ticket_event_id = (int) get_post_meta( $ticket_post_id, '_tribe_wooticket_for_event', true );
			if ( ! in_array( $woo_ticket_event_id, [ (int) $job->original_doc_id ], true ) ) {
				continue;
			}

			$translated_ticket_post_id = apply_filters( 'wpml_object_id', $ticket_post_id, 'product', false, $job->language_code );

			$postarr = [
				'post_type'    => 'product',
				'post_status'  => 'publish',
				'post_title'   => $translation['post_title'],
				'post_excerpt' => $translation['post_excerpt'],
				'post_name'    => sanitize_title_with_dashes( $translation['post_title'] ),
			];

			remove_action( 'save_post', [ $wpml_post_translations, 'save_post_actions' ], 100 );
			if ( $translated_ticket_post_id && $translated_ticket_post_id != $ticket_post_id ) {
				$postarr['ID'] = $translated_ticket_post_id;
				wp_update_post( $postarr );
			} else {
				$translated_ticket_post_id = wp_insert_post( $postarr );
				$trid                      = $this->sitepress->get_element_trid( $ticket_post_id, 'post_product' );
				$this->sitepress->set_element_language_details( $translated_ticket_post_id, 'post_product', $trid, $job->language_code );
			}
			add_action( 'save_post', [ $wpml_post_translations, 'save_post_actions' ], 100, 2 );

			$event_id = get_post_meta( $ticket_post_id, '_tribe_wooticket_for_event', true );

			$translated_event_id = apply_filters( 'wpml_object_id', $event_id, 'tribe_events', false, $job->language_code );
			update_post_meta( $translated_ticket_post_id, '_tribe_wooticket_for_event', $translated_event_id );

			$this->sync_custom_fields( $ticket_post_id, $translated_ticket_post_id );

			$this->save_ticket_meta_translations( $ticket_post_id, $translated_ticket_post_id, $data );
		}
	}

	private function append_tickets_meta( $package, $ticket_id, $original_ticket_id ) {

		$ticket_meta = get_post_meta( $ticket_id, '_tribe_tickets_meta', true );
		if ( is_array( $ticket_meta ) ) {
			foreach ( $ticket_meta as $k => $meta ) {
				$package['contents'][ 'rsvp_tickets_' . $original_ticket_id . '_meta_' . $k . '_label' ] = [
					'translate' => 1,
					'data'      => $this->job_helper->encode_field_data( $meta['label'] ),
					'format'    => 'base64',
				];
				$package['contents'][ 'rsvp_tickets_' . $original_ticket_id . '_meta_' . $k . '_slug' ]  = [
					'translate' => 1,
					'data'      => $this->job_helper->encode_field_data( $meta['slug'] ),
					'format'    => 'base64',
				];
				if ( isset( $meta['extra']['options'] ) ) {
					foreach ( $meta['extra']['options'] as $option_id => $option_name ) {

						$package['contents'][ 'rsvp_tickets_' . $original_ticket_id . '_meta_' . $k . '_option_' . $option_id ] = [
							'translate' => 1,
							'data'      => $this->job_helper->encode_field_data( $option_name ),
							'format'    => 'base64',
						];

					}
				}
			}
		}

		return $package;
	}

	private function save_ticket_meta_translations( $ticket_id, $translated_ticket_id, $data ) {
		$ticket_meta            = get_post_meta( $ticket_id, '_tribe_tickets_meta', true );
		$translated_ticket_meta = $ticket_meta;
		if ( is_array( $ticket_meta ) ) {

			foreach ( $ticket_meta as $k => $meta ) {
				$key = 'rsvp_tickets_' . $ticket_id . '_meta_' . $k . '_label';
				if ( isset( $data[ $key ] ) && 'on' === $data[ $key ]['finished'] ) {
					$translated_ticket_meta[ $k ]['label'] = $data[ $key ]['data'];
				}

				$key = 'rsvp_tickets_' . $ticket_id . '_meta_' . $k . '_slug';
				if ( isset( $data[ $key ] ) && 'on' === $data[ $key ]['finished'] ) {
					$translated_ticket_meta[ $k ]['slug'] = $data[ $key ]['data'];
				}

				if ( isset( $meta['extra']['options'] ) ) {
					foreach ( $meta['extra']['options'] as $option_id => $option_name ) {
						$key = 'rsvp_tickets_' . $ticket_id . '_meta_' . $k . '_option_' . $option_id;
						if ( isset( $data[ $key ] ) && 'on' === $data[ $key ]['finished'] ) {
							$translated_ticket_meta[ $k ]['extra']['options'][ $option_id ] = $data[ $key ]['data'];
						}
					}
				}
			}
		}

		update_post_meta( $translated_ticket_id, '_tribe_tickets_meta', $translated_ticket_meta );

		update_post_meta(
			$translated_ticket_id,
			'_tribe_tickets_meta_enabled',
			get_post_meta( $ticket_id, '_tribe_tickets_meta_enabled', true )
		);

	}

	private function sync_custom_fields( $original_ticket_id, $translated_ticket_id ) {
		$custom_fields_sync = [ '_stock', '_manage_stock', 'total_sales', '_price' ];
		foreach ( $custom_fields_sync as $custom_field ) {
			$value = get_post_meta( $original_ticket_id, $custom_field, true );
			if ( $value !== false ) {
				update_post_meta( $translated_ticket_id, $custom_field, $value );
			}
		}
	}

	public function scope_linked_post_id_copy( $enabled, $postIdFrom, $postIdTo ) {
		if ( 'tribe_events' === get_post_type( $postIdTo ) ) {
			add_filter( 'wpml_sync_custom_field_copied_value', [ $this, 'translate_copied_linked_post_id' ], 10, 4 );
		} else {
			remove_filter( 'wpml_sync_custom_field_copied_value', [ $this, 'translate_copied_linked_post_id' ], 10 );
		}

		return $enabled;
	}

	public function translate_copied_linked_post_id( $value, $postIdFrom, $postIdTo, $metaKey ) {
		if ( ! isset( self::LINKED_POST_TYPES[ $metaKey ] ) || ! is_numeric( $value ) || ! $value ) {
			return $value;
		}

		$language = $this->sitepress->get_language_for_element( $postIdTo, 'post_tribe_events' );

		if ( ! $language ) {
			return $value;
		}

		return apply_filters( 'wpml_object_id', (int) $value, self::LINKED_POST_TYPES[ $metaKey ], true, $language );
	}

	public function translate_linked_post_ids_after_copy( $postIdFrom, $postIdTo, $metaKey ) {
		if ( ! isset( self::LINKED_POST_TYPES[ $metaKey ] ) || 'tribe_events' !== get_post_type( $postIdTo ) ) {
			return;
		}

		foreach ( (array) get_post_meta( $postIdTo, $metaKey, false ) as $value ) {
			$translated = $this->translate_copied_linked_post_id( $value, $postIdFrom, $postIdTo, $metaKey );
			if ( (string) $translated !== (string) $value ) {
				update_post_meta( $postIdTo, $metaKey, $translated, $value );
			}
		}
	}

	public function is_batch_writer_callback_safe( $isSafe, $hookName, $callback ) {
		return $isSafe || ( 'wpml_after_copy_custom_field' === $hookName && [ $this, 'translate_linked_post_ids_after_copy' ] === $callback );
	}

	public function pre_select_translated_venue() {
		$current_screen = get_current_screen();
		if ( $current_screen->base === 'post' && $current_screen->action === 'add' && $current_screen->id === 'tribe_events' ) {
			if ( isset( $_GET['trid'] ) && isset( $_GET['lang'] ) && isset( $_GET['source_lang'] ) ) {
				$event_translations = $this->sitepress->get_element_translations( $_GET['trid'], 'post_tribe_events' );
				$original_event_id  = $event_translations[ $_GET['source_lang'] ]->element_id;
				$original_venue_id  = get_post_meta( $original_event_id, '_EventVenueID', true );
				if ( $original_venue_id ) {
					$translated_venue_id = apply_filters( 'wpml_object_id', $original_venue_id, 'tribe_venue', false, $_GET['lang'] );
					if ( $translated_venue_id ) {
						echo "<script type=\"text/javascript\">
								jQuery('#saved_tribe_venue').val($translated_venue_id);
							  </script>";
					}
				}
			}
		}
	}

	public function sync_rsvp_fields_on_attendee_created( $order_id, $post_id, $attendee_order_status ) {

		$rsvp_post_id = isset( $_POST['product_id'][0] ) ? $_POST['product_id'][0] : false;
		if ( $rsvp_post_id ) {
			$rsvp_trid         = $this->sitepress->get_element_trid( $rsvp_post_id, 'post_tribe_rsvp_tickets' );
			$rsvp_translations = $this->sitepress->get_element_translations( $rsvp_trid, 'post_tribe_rsvp_tickets' );

			foreach ( $rsvp_translations as $translation ) {
				if ( $translation->element_id != $rsvp_post_id ) {
					$this->sync_custom_fields( $rsvp_post_id, $translation->element_id );
				}
			}
		}
	}

	public function get_translated_organizer_ids( $organizer_ids, $event_id ) {
		foreach ( $organizer_ids as $key => $organizer_id ) {
			$organizer_ids[ $key ] = apply_filters( 'wpml_object_id', $organizer_id, 'tribe_organizer', true );
		}
		return $organizer_ids;
	}

}
