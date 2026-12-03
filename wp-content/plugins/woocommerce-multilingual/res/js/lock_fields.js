// A synced field that a widget changes: the jQuery UI date picker opens on focus and sets the date on a click,
// and the "Cancel" link of a sale schedule empties the dates. readonly stops none of them (wpmldev-12221).
// A listener on the document in the capture phase stops these events before the widget's handlers get them.
// The input stays enabled, so the browser still posts its value.
// wcml_lock_widgets() is global because wcml-bookings.js calls it too.
var wcml_lock_widgets, wcml_lock_sale_schedule;

( function(){
    var LOCKED_WIDGET_CLASS = 'wcml-locked-widget';

    wcml_lock_widgets = function( $elements ){
        $elements.addClass( LOCKED_WIDGET_CLASS );
        $elements.filter( 'a' ).attr( 'aria-disabled', 'true' ).css( { opacity: 0.5, cursor: 'default' } );
    };

    // The sale dates and the "Schedule" and "Cancel" links of a product or of a variation.
    wcml_lock_sale_schedule = function( $root ){
        wcml_lock_widgets( $root.find( '.sale_price_dates_fields input, .sale_schedule, .cancel_sale_schedule' ) );
    };

    var isLockedWidget = function( element ){
        if ( ! element.closest ) {
            return false;
        }
        if ( element.closest( '.' + LOCKED_WIDGET_CLASS ) ) {
            return true;
        }
        // A date picker with showOn "button" (WooCommerce Bookings) opens from an image that jQuery UI adds next to
        // the input, maybe after this script ran.
        var trigger = element.closest( '.ui-datepicker-trigger' );

        return !! trigger && !! trigger.parentNode && !! trigger.parentNode.querySelector( '.' + LOCKED_WIDGET_CLASS );
    };

    [ 'mousedown', 'touchstart', 'click', 'focus', 'keydown' ].forEach( function( type ){
        document.addEventListener( type, function( event ){
            if ( ! isLockedWidget( event.target ) ) {
                return;
            }
            // Keep the browser's own key actions (Tab, keyboard selection and copy): readonly already stops typing.
            // The mouse cannot select the text of a locked field, because a mousedown would open the widget.
            if ( 'keydown' !== type && event.cancelable ) {
                event.preventDefault();
            }
            event.stopPropagation();
        }, true );
    } );
} )();

jQuery(function($){
    var i;

    // A filter can add an entry that is not a valid selector. Skip it, so one entry does not stop the script.
    var find = function( selector ) {
        try {
            return $( selector );
        } catch ( e ) {
            return $();
        }
    };

    var ids = [
        '_virtual',
        '_downloadable',
        'product-type',
        '_backorders',
        '_manage_stock',
        '_stock',
        '_low_stock_amount',
        '_stock_status',
        '_sold_individually',
        'comment_status',
        '_tax_status',
        '_tax_class',
        'parent_id',
        'crosssell_ids',
        'upsell_ids',
        'grouped_products',
        'product_shipping_class',
        '_customs_country_of_origin'
    ];

    if( unlock_fields.file_paths == 1 ){
        ids.push('_download_type');
    }
    ids = ids.concat( non_standard_fields.ids );

    $('.wcml_prod_hidden_notice').prependTo('#woocommerce-product-data');

    // The fields this script disables. The submit handler enables them again, so the browser posts their values.
    // A field that was already disabled stays out, so the handler does not enable a field another script disabled.
    var $locked = $();
    for (i = 0; i < ids.length; i++) {
        var $el = find('#'+ids[i]);
        if (!$el.length) {
            $el = find('*[name="'+ids[i]+'"]');
        }
        $locked = $locked.add($el.filter(':enabled'));
        $el.prop('disabled', true);
        $el.after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
    }

    var buttons = [
        'add_variation',
        'link_all_variations',
        'attribute_taxonomy',
        'save_attributes',
        'add_new_attribute',
        'product_attributes .remove_row',
        'add_attribute',
        'add_custom_attribute',
        'select_all_attributes',
        'select_no_attributes',
        'wc-attribute-search',
        'edit-visibility'
    ];
    buttons = buttons.concat( non_standard_fields.classes );

    if( unlock_fields.file_paths == 1 ){
        buttons.push('downloadable_files .upload_file_button');
        buttons.push('downloadable_files .insert');
        buttons.push('downloadable_files .delete');

        $('.downloadable_files .upload_file_button,.downloadable_files .insert,.downloadable_files .delete')
            .on('click', function(){ return false; });
    }

    for (i = 0; i < buttons.length; i++) {
        var $buttons = find('.'+buttons[i]);
        $locked = $locked.add($buttons.filter(':enabled'));
        $buttons.prop('disabled',true);
        $buttons.after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
    }

    // Selectors from wcml_js_lock_fields_selectors (the per-language entities' copied fields).
    // Each locked control gets one lock icon: an element several selectors match is locked once, and an element
    // inside another locked element (the product search inside the Bundled Products panel's "Add Product" button)
    // is locked without an icon of its own.
    var selectors = non_standard_fields.selectors || [];
    var $selected = $();
    for (i = 0; i < selectors.length; i++) {
        $selected = $selected.add(find(selectors[i]));
    }
    $selected.each(function(){
        $(this).prop('disabled', true);
        if (!$(this).is(':input')) {
            $(this).css('pointer-events', 'none').on('click', function(){ return false; });
        }
        if (!$(this).parents().filter($selected).length) {
            $(this).after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
        }
    });

    $('#visibility .edit-visibility span').on('click', function() { return false; });

    $('.remove_variation').each(function(){
        $(this).prop('disabled', true);
        $(this).after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show().css('float','right'));
    });

    var inpt_names = [
        '_width',
        '_height',
        '_sku',
        '_global_unique_id',
        '_length',
        '_weight',
        'product_length',
        '_regular_price',
        '_sale_price',
        '_sale_price_dates_from',
        '_sale_price_dates_to',
        '_customs_commodity_code',
        '_customs_description'
    ];

    if( unlock_fields.file_paths == 1 ){
        inpt_names.push('_download_limit');
        inpt_names.push('_download_expiry');
        inpt_names.push('_wc_file_names[]');
        inpt_names.push('_wc_file_urls[]');
    }
    inpt_names = inpt_names.concat( non_standard_fields.input_names );

    if( unlock_fields.menu_order == 1 ){
        inpt_names.push('menu_order');
    }

    for (i = 0; i < inpt_names.length; i++) {
        $('input[name="'+inpt_names[i]+'"]').prop('readonly', true);

        $('.dimensions_field span.wrap').css('float','left');
        if( inpt_names[i] == '_width' || inpt_names[i] == '_height' || inpt_names[i] == '_length' ){
            $('input[name="'+inpt_names[i]+'"]').css('margin-right',0);
            $('input[name="'+inpt_names[i]+'"]').css('float','none');
            $('input[name="'+inpt_names[i]+'"]').css('width','29%');

        }

        if( inpt_names[i] == '_sale_price_dates_to' ){
            $('input[name="'+inpt_names[i]+'"]').after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').css('float','left').show());
        }else{
            $('input[name="'+inpt_names[i]+'"]').after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
        }


    }

    wcml_lock_sale_schedule( $( '#general_product_data' ) );

    $('#product_attributes td textarea,#product_attributes input[type="text"]').each(function(){
        $(this).prop('readonly', true);
        $(this).after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
    });


    $(
        '#product_attributes input[type="checkbox"],' +
        '#_featured,' +
        '#product_attributes select.attribute_values'
    ).each(function () {
        // WooCommerce saves "featured" as unchecked when _featured is not posted.
        if (this.id === '_featured') {
            $locked = $locked.add($(this).filter(':enabled'));
        }
        $(this).prop('disabled', true);
        $(this).after($('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
    });

    $('form#post input[type="submit"]').click(function(){
        $locked.prop('disabled', false);
        // Post the locked values as they are shown; the sync writes the original's values on save.
        for (i = 0; i < selectors.length; i++) {
            find(selectors[i]).filter(':input').prop('disabled', false);
        }
        $('.woocommerce_variation select,#variable_product_options .toolbar select,.woocommerce_variation input[type="checkbox"],#product_attributes input[type="checkbox"]').each(function(){
            $(this).prop('disabled', false);
        });
    });

});

var wcml_lock_variation_fields = function( file_path_sync ){

    var check_attr = jQuery('.woocommerce_variation>h3 select').prop('disabled');

    if (typeof check_attr !== typeof undefined && check_attr !== false) {
        return;
    }

    jQuery('.woocommerce_variation>h3 select, #variable_product_options .toolbar select, .show_if_variation_manage_stock select').each(function(){

        jQuery(this).prop('disabled', true);
        jQuery(this).parent().append('<input type="hidden" name="'+jQuery(this).attr('name')+'" value="'+jQuery(this).val()+'" />');
        jQuery(this).after(jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
    });

    var i = 0;
    var inpt_names = [
        '_width',
        '_height',
        '_sku',
        '_global_unique_id',
        '_length',
        '_weight',
        'product_length',
        '_regular_price',
        '_sale_price',
        '_sale_price_dates_from',
        '_sale_price_dates_to',
        '_stock',
        '_low_stock_amount',
        '_download_limit',
        '_download_expiry',
        '_customs_commodity_code',
        '_customs_description'
    ];

    for (i = 0; i < inpt_names.length; i++) {

        //variation fields
        jQuery('input[name^="variable'+inpt_names[i]+'"]').each(function(){
            jQuery(this).prop('readonly', true);
            jQuery(this).after(jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
        });
    }

    wcml_lock_sale_schedule( jQuery( '.woocommerce_variation' ) );

    //variation fields
    var var_checkboxes = ['_enabled','_is_downloadable','_is_virtual','_manage_stock'];
    for (i = 0; i < var_checkboxes.length; i++) {
        jQuery('input[name^="variable'+var_checkboxes[i]+'"]').each(function(){
            jQuery(this).prop('disabled', true);
            if( jQuery(this).prop('checked') ){
                jQuery(this).parent().append('<input type="hidden" name="'+jQuery(this).attr('name')+'" value="'+jQuery(this).val()+'" />');
            }
            jQuery(this).after(jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
        });
    }

    var var_selectboxes = ['_stock_status','_shipping_class','_tax_class','_customs_country_of_origin'];
    for (i = 0; i < var_selectboxes.length; i++) {
        jQuery('select[name^="variable'+var_selectboxes[i]+'"]').each(function(){
            jQuery(this).prop('disabled', true);
            jQuery(this).parent().append('<input type="hidden" name="'+jQuery(this).attr('name')+'" value="'+jQuery(this).val()+'" />');
            jQuery(this).after(jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show());
        });
    }

    if( file_path_sync ){

        for (var key in file_path_sync) {

            if( file_path_sync[ key ] == 1){

                jQuery('input[name^="_wc_variation_file_names['+key+']"]').each(function(){
                    jQuery(this).prop('readonly', true);
                });

                jQuery('input[name^="_wc_variation_file_urls['+key+']"]').each(function(){
                    jQuery(this).prop('readonly', true);
                    jQuery(this).closest('tr').find('.upload_file_button').prop('disabled', true);
                    jQuery(this).closest('tr').find('.delete').prop('disabled', true);
                    jQuery(this).closest('tr').find('.delete').after(jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show().css('float','right'));
                });

                jQuery('input[name^="_wc_variation_file_urls['+key+']"]').closest('table').find('.insert').prop('disabled', true);
                jQuery('input[name^="_wc_variation_file_urls['+key+']"]').closest('table').find('.insert').after( jQuery('.wcml_lock_img').clone().removeClass('wcml_lock_img').show().css('float','left') );

            }

        }

    }

}