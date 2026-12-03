jQuery( document ).ready( function ( $ ) {

	$( '.vc_post-custom-layout' ).on( 'click', selectLayout );
	$( '#vc_ui-panel-post-settings .vc_post-custom-layout' )
		.on( 'click', setLayoutToPageSettingsStorage )
		.on( 'click', setSettingsLayout );
	$( document ).on( 'wpbPageSettingRollBack', function ( event ) {
		if ( event.detail.custom_layout ) {
			switchLayout( event.detail.custom_layout.currentValue );
		}
	});

	function selectLayout ( e ) {
		let selectedLayout = $( e.currentTarget );
		const layoutName = selectedLayout.attr( 'data-post-custom-layout' );

		const usePreloadedFrontendDefaultLayout = isPreloadedFrontendDefaultLayout( layoutName, selectedLayout );

		if ( isFrontendSettingsReloadLayout( layoutName, selectedLayout ) ) {
			return;
		}

		if ( window.vc_mode === 'admin_page' || usePreloadedFrontendDefaultLayout ) {
			// Prevent page jump in the backend editor and page reload for the preloaded frontend default layout.
			e.preventDefault();
		}
		const editorWrapper = $( '#wpb_wpbakery' );

		$( '#vc_settings-post_template' ).toggle( layoutName !== 'blank' );

		// add class that help us to hide some elements on a page that should not
		// be visible when the layout is selected
		if ( editorWrapper.length ) {
			selectedLayout = $( '#vc_ui-panel-post-settings .vc_post-custom-layout[data-post-custom-layout=' + layoutName + ']' );

			editorWrapper.find( '.vc_navbar' ).addClass( 'vc_post-custom-layout-selected' );
			editorWrapper.find( '.metabox-composer-content' ).addClass( 'vc_post-custom-layout-selected' );
		}

		if ( usePreloadedFrontendDefaultLayout ) {
			setFrontendLayoutUrlParam( layoutName );
		}

		switchLayout( layoutName, selectedLayout );
	}

	function isPreloadedFrontendDefaultLayout ( layoutName, selectedLayout ) {
		return window.vc_mode === 'admin_frontend_editor' &&
			layoutName === 'default' &&
			! selectedLayout.closest( '#vc_ui-panel-post-settings' ).length;
	}

	function isFrontendSettingsReloadLayout ( layoutName, selectedLayout ) {
		return window.vc_mode === 'admin_frontend_editor' &&
			[ 'blank', 'default' ].includes( layoutName ) &&
			selectedLayout.closest( '#vc_ui-panel-post-settings' ).length;
	}

	function togglePreloadedFrontendDefaultLayout ( isDefaultLayout ) {
		if ( window.vc_mode !== 'admin_frontend_editor' ) {
			return;
		}

		$( '.vc_navbar-frontend, #vc_no-content-helper, #vc_inline-frame-wrapper' )
			.toggleClass( 'vc_post-custom-layout-selected', isDefaultLayout );
	}

	function setFrontendLayoutUrlParam ( layoutName ) {
		const currentUrl = new URL( window.location.href );

		currentUrl.searchParams.set( 'vc_post_custom_layout', layoutName );
		window.history.replaceState({}, '', currentUrl.toString() );
	}

	function switchLayout ( layoutName, selectedLayout = false ) {
		if ( ! selectedLayout ) {
			selectedLayout = $( '.vc_post-custom-layout[data-post-custom-layout=' + layoutName + ']' );
		}

		selectedLayout.addClass( 'vc-active-post-custom-layout' );
		selectedLayout.siblings().removeClass( 'vc-active-post-custom-layout' );
		togglePreloadedFrontendDefaultLayout( layoutName === 'default' );

		// set the input that helps us save layout values to post meta
		$( 'input[name=vc_post_custom_layout]' ).val( layoutName );
	}

	function setSettingsLayout ( e ) {
		if ( window.vc_mode !== 'admin_frontend_editor' ) {
			return;
		}

		if ( isFrontendSettingsReloadLayout( $( e.currentTarget ).attr( 'data-post-custom-layout' ), $( e.currentTarget ) ) ) {
			setPageSettingsUrlParam( e.currentTarget );
			return;
		}

		e.preventDefault();

		const currentUrl = new URL( window.location.href );
		const params = currentUrl.searchParams;

		params.delete( 'vc_post_custom_layout' );

		// Update the browser's URL without reloading the page
		window.history.replaceState({}, '', currentUrl.origin + currentUrl.pathname + '?' + params.toString() );

		selectLayout( e );
	}

	function setPageSettingsUrlParam ( control ) {
		const controlUrl = new URL( $( control ).attr( 'href' ), window.location.href );

		controlUrl.searchParams.set( 'vc_page_settings', 'true' );
		$( control ).attr( 'href', controlUrl.toString() );
	}

	function setLayoutToPageSettingsStorage ( e ) {
		const selectedLayout = $( e.currentTarget );
		const currentValue = selectedLayout.attr( 'data-post-custom-layout' );
		const previousValue = currentValue === 'default' ? 'blank' : 'default';
		const id = 'custom_layout';
		const payload = window.vc.pagesettingseditor || {};
		payload[ id ] = {
			currentValue: currentValue,
			previousValue: previousValue
		};

		window.vc.pagesettingseditor = payload;
	}
});
