/* global jQuery, wp, surAdmin */
jQuery( function ( $ ) {
	var $radios = $( 'input[name="target_type"]' );

	function toggleTarget() {
		var type = $radios.filter( ':checked' ).val() || 'url';
		$( '.sur-target' ).hide();
		$( '.sur-target-' + type ).show();
	}
	$radios.on( 'change', toggleTarget );
	toggleTarget();

	var frame;
	$( '#sur-media-pick' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! frame ) {
			frame = wp.media( {
				title: surAdmin.frameTitle,
				button: { text: surAdmin.frameButton },
				multiple: false
			} );
			frame.on( 'open', function () {
				var id = parseInt( $( '#sur-media-id' ).val(), 10 );
				if ( id ) {
					var attachment = wp.media.attachment( id );
					attachment.fetch();
					frame.state().get( 'selection' ).reset( [ attachment ] );
				}
			} );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				$( '#sur-media-id' ).val( a.id );
				$( '#sur-media-label' ).text( a.filename || a.title );
			} );
		}
		frame.open();
	} );

	$( '.sur-delete' ).on( 'click', function ( e ) {
		if ( ! window.confirm( $( this ).data( 'confirm' ) ) ) {
			e.preventDefault();
		}
	} );
} );
