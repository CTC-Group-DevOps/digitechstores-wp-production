/**
 * Deferred blocks: send every sealed placeholder on the page to the evaluate
 * endpoint in one batch, insert the HTML it returns before each placeholder,
 * and ask again when the cart changes or a new placeholder arrives. The
 * server decides; this only sends tokens and inserts what comes back.
 */
( function () {
	'use strict';

	const settings = window.wcccDeferred;

	if ( ! settings || ! settings.url || ! window.fetch ) {
		return;
	}

	const SELECTOR = 'template[data-wccc-deferred]';
	const BATCH = 100;
	const MAX_BYTES = 7 * 1024 * 1024;
	const ROUNDS = 5;
	const DEBOUNCE = 250;

	const state = new WeakMap();
	const known = new WeakSet();
	let nonce = settings.nonce || '';
	let running = false;
	let again = false;
	let timer = 0;

	/**
	 * POST one batch of tokens.
	 *
	 * @param {string[]} tokens
	 * @param {boolean}  withNonce Whether to send X-WP-Nonce.
	 * @return {Promise<Response>}
	 */
	function post( tokens, withNonce ) {
		const headers = { 'Content-Type': 'application/json' };

		if ( withNonce && nonce ) {
			headers[ 'X-WP-Nonce' ] = nonce;
		}

		return fetch( settings.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers,
			body: JSON.stringify( { tokens } ),
		} );
	}

	/**
	 * Whether a response is core's stale-nonce rejection.
	 *
	 * @param {Response} response
	 * @return {Promise<boolean>}
	 */
	async function isInvalidNonce( response ) {
		if ( 403 !== response.status ) {
			return false;
		}

		try {
			const body = await response.json();
			return !! body && 'rest_cookie_invalid_nonce' === body.code;
		} catch ( e ) {
			return false;
		}
	}

	/**
	 * Fetch a fresh REST nonce. Resolves '' for a guest or any failure.
	 *
	 * @return {Promise<string>}
	 */
	async function refreshNonce() {
		if ( ! settings.nonceUrl ) {
			return '';
		}

		try {
			const response = await fetch( settings.nonceUrl, { credentials: 'same-origin' } );

			if ( 200 !== response.status ) {
				return '';
			}

			const text = ( await response.text() ).trim();
			return text && '0' !== text ? text : '';
		} catch ( e ) {
			return '';
		}
	}

	/**
	 * Evaluate one batch. Resolves the results array, or null when the
	 * request failed and the blocks stay as they are.
	 *
	 * @param {string[]} tokens
	 * @return {Promise<Array|null>}
	 */
	async function evaluate( tokens ) {
		try {
			let response = await post( tokens, true );

			if ( await isInvalidNonce( response ) ) {
				const fresh = await refreshNonce();

				if ( fresh ) {
					nonce = fresh;
					response = await post( tokens, true );
				} else {
					nonce = '';
					response = await post( tokens, false );
				}
			}

			if ( ! response.ok ) {
				return null;
			}

			const body = await response.json();
			return body && Array.isArray( body.results ) ? body.results : null;
		} catch ( e ) {
			return null;
		}
	}

	/**
	 * Every placeholder a node is or contains.
	 *
	 * @param {Node} node
	 * @return {Element[]}
	 */
	function anchorsIn( node ) {
		if ( node.nodeType !== Node.ELEMENT_NODE ) {
			return [];
		}

		const found = Array.from( node.querySelectorAll( SELECTOR ) );

		if ( node.matches( SELECTOR ) ) {
			found.push( node );
		}

		return found;
	}

	/**
	 * Show or hide the block for one placeholder.
	 *
	 * @param {Element} anchor
	 * @param {Object}  result { match, html }.
	 */
	function apply( anchor, result ) {
		if ( ! result || 'object' !== typeof result ) {
			return;
		}

		// A theme script may have replaced the anchor's container meanwhile.
		if ( ! anchor.parentNode ) {
			return;
		}

		const current = state.get( anchor );

		if ( true === result.match && 'string' === typeof result.html ) {
			// Already inserted and still in the document: scripts in it ran once.
			if (
				current &&
				current.html === result.html &&
				current.nodes.every( ( node ) => node.isConnected )
			) {
				return;
			}

			clear( anchor );

			const range = document.createRange();
			range.selectNode( anchor );
			const fragment = range.createContextualFragment( result.html );
			const nodes = Array.from( fragment.childNodes );

			// Placeholders this HTML brings are sent by the round that follows.
			nodes.forEach( ( node ) => anchorsIn( node ).forEach( ( nested ) => known.add( nested ) ) );

			anchor.parentNode.insertBefore( fragment, anchor );
			state.set( anchor, { html: result.html, nodes } );
		} else if ( false === result.match ) {
			clear( anchor );
		}
	}

	/**
	 * Remove the nodes inserted for a placeholder and forget them, along
	 * with those of every placeholder the removed nodes are or contain.
	 *
	 * @param {Element} anchor
	 */
	function clear( anchor ) {
		const current = state.get( anchor );

		if ( ! current ) {
			return;
		}

		state.delete( anchor );

		current.nodes.forEach( ( node ) => {
			anchorsIn( node ).forEach( clear );

			if ( node.parentNode ) {
				node.parentNode.removeChild( node );
			}
		} );
	}

	/**
	 * Split anchors into batches of at most BATCH tokens and MAX_BYTES of
	 * token text, under the endpoint's body cap.
	 *
	 * @param {Element[]} anchors
	 * @return {Element[][]}
	 */
	function batches( anchors ) {
		const out = [];
		let batch = [];
		let bytes = 0;

		anchors.forEach( ( anchor ) => {
			const size = anchor.getAttribute( 'data-wccc-deferred' ).length;

			if ( batch.length && ( batch.length >= BATCH || bytes + size > MAX_BYTES ) ) {
				out.push( batch );
				batch = [];
				bytes = 0;
			}

			batch.push( anchor );
			bytes += size;
		} );

		if ( batch.length ) {
			out.push( batch );
		}

		return out;
	}

	/**
	 * Evaluate every placeholder on the page, then any that the inserted
	 * HTML brought with it, up to ROUNDS rounds.
	 */
	async function run() {
		if ( running ) {
			again = true;
			return;
		}

		running = true;

		try {
			const sent = new Set();

			for ( let round = 0; round < ROUNDS; round++ ) {
				const anchors = Array.from( document.querySelectorAll( SELECTOR ) ).filter( ( anchor ) => ! sent.has( anchor ) );

				if ( ! anchors.length ) {
					break;
				}

				for ( const batch of batches( anchors ) ) {
					batch.forEach( ( anchor ) => {
						sent.add( anchor );
						known.add( anchor );
					} );

					const results = await evaluate( batch.map( ( anchor ) => anchor.getAttribute( 'data-wccc-deferred' ) ) );

					if ( results ) {
						batch.forEach( ( anchor, index ) => {
							try {
								apply( anchor, results[ index ] );
							} catch ( e ) {
								// One unusable anchor leaves the rest to resolve.
							}
						} );
					}
				}
			}
		} finally {
			running = false;

			if ( again ) {
				again = false;
				trigger();
			}
		}
	}

	/**
	 * Start a run whose failure stays inside it.
	 */
	function trigger() {
		run().catch( () => {} );
	}

	/**
	 * Run once the cart and the page have stopped changing for DEBOUNCE ms.
	 */
	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( trigger, DEBOUNCE );
	}

	/**
	 * Follow the page after it loaded: a script that swaps markup in (the
	 * Product Collection block changing page) brings placeholders nobody has
	 * sent, and takes away placeholders whose inserted block it leaves behind.
	 *
	 * What this script inserts and removes itself starts no run: the
	 * placeholders it inserts are known, and removing never schedules.
	 *
	 * @param {MutationRecord[]} records
	 */
	function follow( records ) {
		let fresh = false;

		subscribeToStore();

		records.forEach( ( record ) => {
			// The token of a placeholder that stayed in place was replaced.
			if ( 'attributes' === record.type ) {
				fresh = true;
				return;
			}

			record.removedNodes.forEach( ( node ) => {
				anchorsIn( node ).forEach( ( anchor ) => {
					if ( ! anchor.isConnected ) {
						clear( anchor );
						// Put back later, it is a placeholder nobody has sent.
						known.delete( anchor );
					}
				} );
			} );

			record.addedNodes.forEach( ( node ) => {
				if ( anchorsIn( node ).some( ( anchor ) => ! known.has( anchor ) ) ) {
					fresh = true;
				}
			} );
		} );

		if ( fresh ) {
			schedule();
		}
	}

	let subscribed = false;

	/**
	 * The parts of the block cart that conditions can read, as one string;
	 * null until the cart data has resolved, so this never triggers a cart
	 * fetch.
	 *
	 * @return {string|null}
	 */
	function cartFingerprint() {
		const store = window.wp.data.select( 'wc/store/cart' );

		if ( ! store.hasFinishedResolution( 'getCartData', [] ) ) {
			return null;
		}

		const data = store.getCartData();

		return JSON.stringify( {
			i: ( data.items || [] ).map( ( item ) => [ item.key, item.quantity ] ),
			t: data.totals ? data.totals.total_price : null,
			c: ( data.coupons || [] ).map( ( coupon ) => coupon.code ),
		} );
	}

	/**
	 * Follow the block cart store once it is on the page. The Mini-Cart block
	 * of WooCommerce 9.0 loads the store when its drawer is first used, so
	 * this is tried again whenever the page changes.
	 */
	function subscribeToStore() {
		if ( subscribed || ! window.wp || ! window.wp.data || ! window.wp.data.select( 'wc/store/cart' ) ) {
			return;
		}

		subscribed = true;

		let last = cartFingerprint();

		window.wp.data.subscribe( () => {
			const now = cartFingerprint();

			if ( null === now ) {
				return;
			}

			if ( null !== last && now !== last ) {
				schedule();
			}

			last = now;
		}, 'wc/store/cart' );
	}

	/**
	 * First run, then listen for cart changes and new placeholders.
	 */
	function start() {
		trigger();

		if ( window.MutationObserver ) {
			new MutationObserver( follow ).observe( document.body, {
				childList: true,
				subtree: true,
				attributes: true,
				attributeFilter: [ 'data-wccc-deferred' ],
			} );
		}

		subscribeToStore();

		if ( 'complete' !== document.readyState ) {
			window.addEventListener( 'load', subscribeToStore );
		}

		document.body.addEventListener( 'wc-blocks_added_to_cart', schedule );
		document.body.addEventListener( 'wc-blocks_removed_from_cart', schedule );

		// The Mini-Cart block changes the cart with no block cart store on the
		// page, and says so on window.
		window.addEventListener( 'wc-blocks_store_sync_required', schedule );

		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'added_to_cart removed_from_cart updated_cart_totals updated_checkout', schedule );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
