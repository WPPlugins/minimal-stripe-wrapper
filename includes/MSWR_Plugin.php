<?php
/*
 * Class MSWR_Plugin
 *
 * Plugin core logic
 */

namespace Webworkz\MSWR;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

use Stripe\Stripe;
use Webworkz\MSWR\Admin\MSWR_Settings;


/*
  intercept the cancelled url in order to update the transaction status
  when Stripe redirects to the cancelled_url, it sends no webhook callbacks
  interim solution. using a custom endpoint may be more robust and prevent a long url
*/
add_action( 'template_redirect', function() {

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET[ 'mswr_reason' ] ) && $_GET[ 'mswr_reason' ] === 'stripe-checkout-cancelled' ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$session_id = isset( $_GET[ 'session_id' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'session_id' ] ) ) : '';

		// Use the Stripe API to retrieve the session details .. provides validation of the session_id
		\Stripe\Stripe::setApiKey( MSWR_Settings::get_stripe_secret_key() );
		try {
			$session = \Stripe\Checkout\Session::retrieve( $session_id );

			// Ensure the session is valid and status is cancelled
			if ( $session && $session->payment_status === 'unpaid' ) {
				MSWR_Database::log_event( 'Stripe Checkout Cancelled', 'User navigated away from Stripe page', $session_id );
				MSWR_Database::update_transaction( [ 'session_id' => $session_id, 'status' => 'cancelled' ] );
			}
		} 
		catch ( Exception $e ) {
			// Handle the error, possibly log it or show an error message
			MSWR_Database::log_event( 'Stripe Checkout Error', 'Failed to retrieve session', $session_id );
		}
		
		// remove the offending query args for a cleaner url
		wp_safe_redirect( esc_url( remove_query_arg( [ 'mswr_reason', 'session_id' ] ) ) );
		exit;	
	}
});

class MSWR_Plugin {
	
	public function __construct() {

		// initialise the Stripe API		
		Stripe::setApiKey( MSWR_Settings::get_stripe_secret_key() ); // either live or test keys depending on settings test-mode
		
		// Stripe debugging .. the default logger writes errors to debug.log (apparently)
		if ( MSWR_Settings::is_debug() )
			\Stripe\Stripe::setLogger( new \Stripe\Util\DefaultLogger() );		
		
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );


		// REST endpoint for stripe webhook
		add_action( 'rest_api_init', function () {
			
//	    header( 'Access-Control-Allow-Origin: http://localhost' );  // Your local domain
//	    header( 'Access-Control-Allow-Credentials: true' );
//	    header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce' );

			// REST endpoint for Stripe webhook
			register_rest_route( 'minimal-stripe-wrapper/v1', '/stripe-webhook', [
				'methods' => 'POST',
				'callback' => [ $this, 'handle_stripe_webhook' ],
				'permission_callback' => function( $request ) {
					
					if ( !$this->get_stripe_webhook_event( $request ) ) {
						return new \WP_Error( 'invalid_signature', 'Invalid signature', [ 'status' => 403 ] );
					}

					return true;					
				},
			]);

		// REST endpoint for stripe button
			register_rest_route( 'minimal-stripe-wrapper/v1', '/create-checkout-session', [
				'methods' => 'POST',
				'callback' => [ $this, 'create_stripe_checkout_session' ],
				'permission_callback' => function( $request ) {

					if ( !$this->validate_rest_request( $request ) ) {
						return new \WP_Error( 'rest_forbidden', 'Invalid nonce.', array( 'status' => 403 ) );
					}

					return true;					
				},
			] );
		});

	}
	
	
	
	/*
	 * enqueue javascript and provide js context via wp_localize_script
	 */
	public function enqueue_scripts() {
		
		// for stripe
		wp_enqueue_script( 'stripe-js', 'https://js.stripe.com/v3/' );
		
		wp_enqueue_script(
			'custom-rest-trigger', 
			plugin_dir_url( __FILE__ ) . 'js/stripe-button-listener.js', 
			['jquery'], 
			mswr_get_file_ver( plugin_dir_path( __FILE__ ) . 'js/stripe-button-listener.js' ), 	// cache busting
			true																										// load in footer
		);

		$nonce = wp_create_nonce( 'wp_rest' );
//		$nonce = ( is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : $this->generate_secure_token() );


		// Pass REST URL and nonce as context for the js
		wp_localize_script( 'custom-rest-trigger', 'customRest', [
			'nonce'   => $nonce,
			'restUrl' => get_rest_url( null, 'minimal-stripe-wrapper/v1/create-checkout-session'),
			'publicKey' => MSWR_Settings::get_stripe_public_key(),
		] );
		
		wp_enqueue_style(
			'mswr-style', 
			plugin_dir_url( __FILE__ ) . 'css/mswr-style.css', 
			array(), 
			mswr_get_file_ver( plugin_dir_path( __FILE__ ) . 'css/mswr-style.css' ), 	// cache busting
		);
		
	}		
	
	

	/*
	 * Start a Stripe Checkout session
	 *
	 * initiated from js via stripe-button-listener.js - REST callback - 
	 */
	public function create_stripe_checkout_session( \WP_REST_Request $request ) {

		MSWR_Database::log_event( 'MSWR invoked by REST request' );

		// shortcode button encodes the atts in the html button element, extract them now
		$json_params = $request->get_json_params();
		
//		error_log( 'create session. json_params = ' . print_r( $json_params, true ) );

		$args = array();		
		if ( isset( $json_params[ 'params' ] ) )
			$args = $json_params[ 'params' ];
		
//		error_log( 'json args = '. print_r( $args, true ) );

    // all css classes associated with the target element (button)
    $classes = $request->get_param( 'class_list' );
    if ( $classes )
    	$args[ 'css_classes' ] = rest_sanitize_array( $classes );
    	
    $via_rest = true;
    return $this->initiate_stripe_payment( $args, $via_rest );
  }
  
  /*
   * @return false if transactions for the user IP exceeds the Settings value
   */
  private function check_rate_limit() {
  	
  	$rate_limit = MSWR_Settings::get_rate_limit();
  	
  	if ( $rate_limit === 0 )
  		return true; // no limit

		$customer_ip = self::get_client_ip(); // Get user IP

		$request_count = MSWR_Database::get_Transaction_Rate_Count( $customer_ip );

		// a null value is a db error. so always return a 'fail'
		if ( is_null( $request_count ) || $request_count >= $rate_limit ) {
			
			MSWR_Database::log_event( 'Rate Limit', "IP {$customer_ip} has been blocked by MSWR because it has exceeded the specified rate limit requests per hour: {$request_count} >= {$rate_limit}" );
			return false;
		}

		return true;
  }
  
	/*
	 */
	static function get_client_ip() {
		
		if ( isset( $_SERVER[ 'REMOTE_ADDR' ] ) && in_array( $_SERVER[ 'REMOTE_ADDR' ], [ '127.0.0.1', '::1' ] ) ) {
			return 'localhost';
		}

    // Prioritized list of headers that may contain the client's real IP
    $ip_sources = [
        'HTTP_CF_CONNECTING_IP',  // Cloudflare-specific, checked only if present
        'HTTP_X_FORWARDED_FOR',   // Standard proxy header (can be spoofed)
        'HTTP_CLIENT_IP',         // Less common but still used
        'HTTP_X_REAL_IP',         // Some proxies set this
        'REMOTE_ADDR'             // Fallback, but may be a proxy's IP
    ];

		foreach ( $ip_sources as $key ) {
			
			// Note: empty() also checks for existence
			if ( !empty( $_SERVER[ $key ] ) ) {
				
				$ip_list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				foreach ( $ip_list as $ip ) {

					$ip = trim( $ip );
					if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
						return $ip; // Return the first valid public IP found
					}
				}
			}
		}

		return 'unknown';
	} 
  

	/*
	 * Start a Stripe Checkout session
	 * API method: may be called directly
	 *
	 * @param $args accepted arguments are:
	 
 			'amount'								( no default ) amount in cents ** REQUIRED
 			'currency'							( default = 'usd' )
			'product' 							( default = 'Payment' )
			'quantity' 		 					( default = 1 )
			'email' 			 					( default = '' ) ** If specified, pre-fills the Stripe Checkout form. If not specified, user must enter email on Stripe Checkout form
			'success_url' 					( default = system-wide plugin option )
			'cancelled_url' 				( default = system-wide plugin option )
			'user_meta'							( '' ) ** OPTIONAL
	 *
	 * @return 
	 *		if $via_rest, returns a WP_REST_Response object or, if error, WP_Error object
	 *		if NOT $via_rest, returns a redirect url or, if error, WP_Error object
	 */
	public function initiate_stripe_payment( $args = array(), $via_rest = false ) {
		
		if ( !is_array( $args ) )
			return;
			
    // remove items with 'empty' values'
    $args = array_filter( $args );

//error_log( 'initial args = ' . print_r( $args, true ) );
    
		if ( !$this->check_rate_limit() ) {
			
			//TODO send email to admin

			$error_message = 'Unable to create Stripe session because rate limit exceeded';
			$http_code = 429; // too many requests
			$customer_ip = self::get_client_ip();

//			if ( $via_rest ) {
				// will cause our js caller to issue a notification to the user via a js popup
				return new \WP_Error( 
    			sprintf(
        		'Error (%s): %s', 
    		    esc_html( $http_code ), 
        		esc_html( $error_message ) 
    			),
    		[ 'status' => esc_html( $http_code ) ] );			
/*			}
			else {
				// leave this up to the caller to handle
				throw new \Exception(
    			sprintf(
        		'Error (%s): %s', 
    		    esc_html( $http_code ), 
        		esc_html( $error_message ) 
    			),
    		esc_html( $http_code ) );			
			}
*/
		}
	
//			MSWR_Database::log_event( 'Initiate Stripe. args', $args  );
		
		$sanitized_args = $this->sanitize_stripe_args( $args );
		
//error_log( 'sanitixed args = ' . print_r( $sanitized_args, true ) );
		

//    error_log( 'sanitised args = ' . print_r( $sanitized_args, true ) );

		// use user-provided email unless set to 'none'
		// if no email provided, use logged-in user email (if user logged in)
		$email = '';
		if ( isset( $sanitized_args[ 'email' ] ) ) {
			if ( $sanitized_args[ 'email' ] === '' ) {
				if ( is_user_logged_in() )
					$email = wp_get_current_user()->user_email;
			}
			else if ( $sanitized_args[ 'email' ] !== 'none' )
				$email = $sanitized_args[ 'email' ];
		}
		
    // define default required values, marged with the args passed in.. all of which may be overwritten in the filter
    $default_args = [ 'currency' => 'usd',
				    					'product' => 'Payment',
				    					'quantity' => 1,
				    					'email' => $email,
				    					'success_url' => MSWR_Settings::get_stripe_success_url(),		
				    					'cancelled_url' => MSWR_Settings::get_stripe_cancelled_url(),
				    				];
				    				
//error_log( 'default args = ' . print_r( $default_args, true ) );				    				
				    				
		// overwrite defaults as required
		$merged_args = array_merge( $default_args, $sanitized_args );
    
//error_log( 'merged args = ' . print_r( $merged_args, true ) );

    /*
     * Filter the parameters sent to the Stripe Checkout
     *
     * @param $class_list All the css classes that are associated with the target element (button). Used to identify the source if there are multiple buttons
     * @param $args A list of recognised parameters with default values. All other keys are ignored.
     *
     * Accepted $args are: defaults in brackets ()
     			'amount'								amount in cents  *REQUIRED*
     			'currency'							( default = 'usd' )
					'product' 							( default = 'Payment' )
					'quantity' 		 					( default = 1 )
					'email' 			 					( If specified, pre-fills the Stripe Checkout form. If not specified, user must enter email on Stripe Checkout form )
					'success_url' 					( default = system-wide plugin option )
					'cancelled_url' 				( default = system-wide plugin option )
					'css_classes'						( array of the css classes applied to the target html element - provided for target identification )
					'user_meta'							additional field added to the transaction which is available in in the filter hook {mswr_transaction_complete}. *OPTIONAL*
																	May be scalar or an array. eg.
																	{array} [ 'user_meta' => 'myValue' ] : 
																		myValue is accessed in the mswr_transaction_
		 *
     */
    $filter_args = apply_filters( 'mswr_pre_stripe_checkout', $merged_args );
    
//		MSWR_Database::log_event( 'Initiate Stripe. filtered args', $filter_args  );
    
    if ( !is_array( $filter_args ) || count( $filter_args ) == 0 ) {
			MSWR_Database::log_event( "Stripe not initiated", "apply_filters( 'mswr_pre_stripe_checkout' ) returned no values"  );
			return new \WP_Error( 'stripe_error', 'Unable to create session: ' . 'No Stripe parameters', ['status' => 500] );
    }

    // re-sanitize after filter
		$filter_args = $this->sanitize_stripe_args( $filter_args );

//error_log( 'filtered args = ' . print_r( $filter_args, true ) );
    
		// use parameters as filtered, except that if the filter has removed them entirely, reinstate them with default required values.
    $args = array_merge( $args, $filter_args );
    
//error_log( 'final Stripe args = ' . print_r( $args, true ) );
    
		try {
			
	    if ( !isset( $args[ 'amount' ] ) )	
	    	throw new \Exception( 'No amount specified' );
	    
	    $amount = $this->sanitize_amount( $args[ 'amount' ] );
	   	if ( $amount === false ) 
	    	throw new \Exception( 'Invalid Amount. Must be > 0' );
	   
	    $surcharge = MSWR_Settings::get_stripe_surcharge( $amount );
	    
	    $amount = (int)($amount + $surcharge);
	    
	    if ( !isset( $args[ 'currency' ] ) )	throw new \Exception( 'No currency specified' );
	    
	    // set up the args sent to the Stripe API. These will also be available in the webhook callback.
			$stripe_args = [
				'payment_method_types' => ['card'],
				'line_items' => [ 
					[
						'price_data' => [
							'currency' => $args[ 'currency' ],
							'product_data' => [
								'name' => $args[ 'product' ],
							],
						'unit_amount' => $amount,
						],
					'quantity' => $args[ 'quantity' ],
					]
				],
				'mode' => 'payment',
				'success_url' => $args[ 'success_url' ],
				'cancel_url' => add_query_arg( // assemble the cancelled_url with a query arg, so we can identify that it was cancelled
					[ 
						'mswr_reason' => 'stripe-checkout-cancelled',
						'session_id' => '{CHECKOUT_SESSION_ID}' 
					], $args[ 'cancelled_url' ] ), 
			];
			
			// If email is set, it will pre-fill the email field in stripe checkout, otherwise Stripe will ask for an email.
			if ( isset( $args[ 'email' ] ) && !empty( $args[ 'email' ] ) )
				$stripe_args[ 'customer_email' ] = $args[ 'email' ];
				
//error_log( 'stripe args = ' . print_r( $stripe_args, true ) );

/* Discontinued using Stripe's usermeta in favour of recording user_meta in the transaction table when the session is created and retreiving it when tx is complete..
 The entire transaction is available in the 'mswr_transaction_complete' filter hook
			// add user defined metadata (if any))
			if ( isset( $args[ 'user_meta' ] ) ) {
				
				if ( is_string( $args[ 'user_meta' ] ) )
					$stripe_args[ 'metadata' ] = [ 'user_meta' => $args[ 'user_meta' ] ]; // single value user_meta=>value
					
				else if ( is_array( $args[ 'user_meta' ] ) )
					$stripe_args[ 'metadata' ] = $args[ 'user_meta' ]; // array of meta
			}
*/				

			$session = \Stripe\Checkout\Session::create( $stripe_args );
			
			MSWR_Database::log_event( 'Stripe session created', $stripe_args, $session->id );
/*			
		$valid_columns = [
			'session_id' 				=> [ 'required' => true ], 
			'payment_intent_id' => [],
			'amount' 						=> [ 'type' => 'float', 'required' => true ], 
			'surcharge' 				=> [ 'type' => 'float', 'required' => true ], 
			'currency' 					=> [ 'required' => true ],  
			'status' 						=> [], 
			'gateway' 					=> [],
			'payment_method' 		=> [], 
			'customer_email' 		=> [ 'required' => true ], 
			'customer_ip' 			=> [ 'type' => 'text', 'required' => false ], // if not provided, will be added
		];
*/			

			// add '(test)' to the gateway id. this will appear in the transactions table to identify test transactions
			$gateway = 'stripe';
			if ( !MSWR_Settings::is_gateway_live() )
				$gateway .= ' (test)';
			
			$transaction_args = [ 
				'session_id' 			=> $session->id,
				'amount' 					=> number_format( $session->amount_total / 100, 2 ),
				'surcharge'				=> number_format( $surcharge / 100, 2 ),
				'currency'				=> $session->currency,
				'gateway'					=> $gateway,
				'customer_email'	=> $session->customer_email,
				'user_meta'				=> ( isset( $args[ 'user_meta' ] ) ? $args[ 'user_meta' ] : null ),
				'customer_ip'			=> self::get_client_ip(),
			];

			MSWR_Database::insert_transaction( $transaction_args );		
			
			if ( $via_rest ) {
				// pass the response back to js which will do the redirect
				return rest_ensure_response( [ 'sessionId' => $session->id ] );
			}
			else {
				
				// redirect to Stripe now
				wp_redirect( esc_url( $session->url ) );
				exit;
			}
    } catch ( \Exception $e ) {

			MSWR_Database::log_event( 'Stripe Error', $e->getMessage(), ( isset( $session ) ? $session->id : null ) );

//			if ( $via_api )
//				throw $e;
//			else {
				return new \WP_Error( 'Stripe_error', 'Unable to create session: ' . $e->getMessage(), [ 'status' => 500 ] );
//			}
    }
	}

// ----------------------------- Stripe Webhook - checkout completed -------------------------

	/*
	 * Get the Stripe event object from the REST request.
	 *
	 * @return the Stripe event object or false if Stripe fails to validate the signature
	 */
	function get_stripe_webhook_event( \WP_REST_Request $request ) {

		$body = $request->get_body();
		$signature = $request->get_header( 'stripe-signature' ); // Get the Stripe signature header

		try {
			// Use Stripe's library to verify the webhook signature
			$event = \Stripe\Webhook::constructEvent(
				$body,
				$signature,
				MSWR_Settings::get_stripe_webhook_secret_key(),
			);
			
			return $event;			
		} 
		catch ( \Stripe\Exception\SignatureVerificationException $e ) {
			
			mswr_error_log( 'Stripe API error in webhook handler', $e->getMessage() );
			
			// Signature verification failed
			MSWR_Database::log_event( 'Stripe API error in webhook handler', $e->getMessage() );
			return false;
		}
	}

	/*
	 * Stripe webhook callback
	 */
	public function handle_stripe_webhook( \WP_REST_Request $request ) {
		
		$event = $this->get_stripe_webhook_event( $request );
		if ( !$event )
			return new \WP_Error( 'invalid_signature', 'Invalid signature', [ 'status' => 400 ] );

		MSWR_Database::log_event( "Processing Stripe {$event->data->object->object} webhook." );
			
		// convert Stripe event type from 'checkout.session.completed' to 'checkout_session_completed' so we can call action hooks...
		$type = str_replace( '.', '_', $event->type );
		/*
		 * Notification of Stripe webhook callback. The action value is the event object as returned by Stripe
		 * eg.
		 *   do_action( 'mswr_checkout_session_completed', $event );
		 *   do_action( 'mswr_payment_intent_succeeded', $event );
		 * etc...
		 *
		 * Note that this hook should return promptly to avoid Stripe webhook from timing out. This will cause Stripe to continuously retry the webhook.
		 * If your task is heavy, run it asynchonously. eg. use wp_schedule_single_event or use a similar strategy.
		 */
		do_action( "mswr_{$type}", $event );

		$event_type = $this->parseEventType( $event->type );

		// payment_intent event
		if ( $event_type[ 'category' ] === 'payment_intent' )	{

			$payment_intent_id = $event->data->object->id;
			
			// there is no session_id in payment_intent events, fetch the associated session_id using the API
			$sessions = \Stripe\Checkout\Session::all( [
				'payment_intent' => $payment_intent_id,
				'limit' => 1,
			] );

			if ( !empty( $sessions->data ) )
				$args[ 'session_id' ] = $sessions->data[ 0 ]->id;
		
			if ( $event_type[ 'subtype' ] === 'succeeded' ) {			
			
				$args[ 'payment_intent_id' ] 	= $payment_intent_id;
				$args[ 'status' ] 						= $event->data->object->status;
				$args[ 'amount' ] 						= number_format( $event->data->object->amount_received / 100, 2 );
				$args[ 'currency' ] 					= $event->data->object->currency;
			}
			else { 		// payment_intent failed
			
				$args [ 'status' ] = $event_type[ 'subtype' ];
			}
		}
		// checkout.session event
		else if ( $event_type[ 'category' ] === 'checkout.session' ) {
			
			$args[ 'session_id' ] = $event->data->object->id;

			if ( $event_type[ 'subtype' ] === 'completed' ) {
				
				// do nothing.. we will wait for the payment_intent to signify a successful payment
				// $args will not be set, transaction will not be updated.
			}
			else { // checkout.session is not 'completed', update the status accordingly.. there will likely be no payment_intent following

				$args[ 'status' ] = $event_type[ 'subtype' ];				
			}
		}

		if ( isset( $args ) ) {
			// update_transaction returns the entire transaction data
			$transaction = MSWR_Database::update_transaction( $args );
			
			if ( $transaction ) {
				do_action( 'mswr_transaction_complete', $transaction );
			}
		}			
			
		return rest_ensure_response( ['status' => 'success' ] );
	}
	

	private function parseEventType( string $eventType ) : array {

		$categories = [ 'checkout.session', 'payment_intent' ]; // Define known categories

		foreach ( $categories as $category ) {
			if ( strpos( $eventType, $category ) === 0) { // Check if event starts with category
				$subtype = substr( $eventType, strlen( $category ) + 1 ); // Extract subtype .. the bit after the category
	
				return [
					'category' => $category,
					'subtype'  => $subtype,
				];
			}
		}

		return [ 'category' => null, 'subtype' => null ]; // Fallback for unknown events
	}




// ----------------------------- validation functions -------------------------


	/*
	 * Use nonce and if user is logged in, check minimum priviledge
	 */
	private function validate_rest_request( $request ) {
		
//		error_log( 'validate_checkout_session_request' );
		
		$nonce = $request->get_header( 'X-WP-Nonce' );

		// Check if nonce exists in the request headers
		if ( !$nonce ) 
			return false;

		if ( !wp_verify_nonce( $nonce, 'wp_rest' ) )
			return false;
			
		if ( is_user_logged_in() )
			return current_user_can( 'read' );
		
		// not logged in, will have no access but at least the nonce validated
		return true;
/*		
		if ( is_user_logged_in() ) {
		
			if ( !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				return false;
			}

			return current_user_can( 'read' );
		}
		else {
			
			return $this->validate_secure_token( $nonce );
		}
*/
	}
	
	/*
	 * Generate a custom validation token (with a timestamp)
	 * need this when there is no logged in user because wp nonce is only valid in a logged-in scenario
	 * uses SALT keys . TODO fail gracefully if SALT keys don't exist or are empty
	 * /
	private function generate_secure_token() {

		$timestamp = time();
		$hash = hash_hmac( 'sha256', $timestamp, AUTH_SALT . NONCE_SALT );

		return base64_encode( json_encode( [ 'timestamp' => $timestamp, 'hash' => $hash ] ) );
	}
	
	/*
	 * Validate the custom validation token
	 * /
	private function validate_secure_token( $token ) {
		
		error_log( 'validate secure_token. token = ' . $token );

		$data = json_decode( base64_decode( $token ), true );

		if ( !$data || empty( $data[ 'timestamp' ] ) || empty( $data[ 'hash' ] ) ) {
			return false; // Invalid format
		}

		// Check if the token is expired (e.g., valid for 5 minutes)
		if ( time() - $data[ 'timestamp' ] > 300 ) {
			return false; // Token expired
		}

		// Recreate hash and compare
		$expected_hash = hash_hmac( 'sha256', $data[ 'timestamp' ], AUTH_SALT . NONCE_SALT );
	
		return hash_equals( $expected_hash, $data[ 'hash' ] );
	}
	

// ----------------------------- sanitization functions  -------------------------
	
  /*
   */
  private function sanitize_amount( $value ) {
  	
		$sanitized = filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return $sanitized !== false ? $sanitized : 0;
  }
  
  /*
   */
  private function sanitize_url( $value ) {
    // Allow empty strings or validate URL.
    $sanitized_url = $value === '' ? '' : esc_url_raw( $value );
    
    if ( filter_var( $sanitized_url, FILTER_VALIDATE_URL ) ) {
			// It's a fully defined URL
			return $sanitized_url;
		}
    else {
			// It's a partially defined URL, so convert it to a full URL
			return home_url( $sanitized_url );
		}
  }
  
  /* 
   * adheres to Stripe's requirements for the metadata field 
   * not used now.. we're using a single meta field, not an array of meta.. too complex for minimal gain /
	private function sanitize_user_metadata( $metadata ) {
		// Ensure $metadata is an array.
		if ( !is_array( $metadata ) ) {
			return [];
		}

		$sanitized_metadata = [];

		foreach ( $metadata as $key => $value ) {
			// Sanitize the key: allow alphanumeric, dashes, and underscores.
			$sanitized_key = preg_replace( '/[^a-zA-Z0-9_\-]/', '', $key );

			// Sanitize the value as a string.
			$sanitized_value = is_scalar( $value ) ? sanitize_text_field( (string)$value ) : '';

			// Add to sanitized metadata if the key is not empty.
			if ( $sanitized_key !== '' ) {
				$sanitized_metadata[ $sanitized_key ] = $sanitized_value;
			}
		}

		return $sanitized_metadata;
	}
  
  /* 
   * Checking and cleaning user-provided args
   */
	private function sanitize_stripe_args( $args ) {

		// Define allowed keys and their sanitization callbacks.
		$allowed_keys = [

			'amount' => function( $value ) {
				return $this->sanitize_amount( $value );
			},

			'currency' => function( $value ) {
				// Restrict to 3-letter lowercase ISO currency codes.
				$sanitized = preg_match( '/^[a-zA-Z]{3}$/', $value ) ? strtolower( $value ) : '';
				return $sanitized;
			},

			'product' => function( $value ) {
				// Ensure it's a string with a max length.
				return is_string( $value ) ? substr( sanitize_text_field( $value ), 0, 255 ) : '';
			},

			'quantity' => function( $value ) {
				return $this->sanitize_amount( $value );
			},
			
			'email' => function( $value ) {
				// validate email, empty string is ok
				return $value === '' ? '' : ( filter_var( $value, FILTER_VALIDATE_EMAIL ) ? : '' );				
			},
			
			'success_url'    => function( $value ) {
				return $this->sanitize_url( $value );
			},
			
			'cancelled_url'    => function( $value ) {
				return $this->sanitize_url( $value );
			},
		
      'css_classes'  => function( $value ) {
				// Ensure css_classes is an associative array.
				return is_array( $value ) ? array_map( 'sanitize_html_class', $value ) : [];
      },

			'user_meta' => function( $meta ) {
//				return $this->sanitize_user_metadata( $value );
				// Ensure it's a string with a max length.
				if ( is_string( $meta ) )
					return substr( sanitize_text_field( $meta ), 0, 255 );
				else if ( is_array( $meta ) ) {
					
			    $sanitized_array = [];

					foreach ( $meta as $key => $value ) {

						// Sanitize both the key and the value
						$sanitized_key = substr( sanitize_text_field( $key ), 0, 255 );
						$sanitized_value = is_scalar( $value ) ? substr( sanitize_text_field( $value ), 0, 255 ) : '';

						$sanitized_array[ $sanitized_key ] = $sanitized_value;
					}

					return $sanitized_array;
				}
				else
					return null;
			},
		];

		// Initialize sanitized arguments.
		$sanitized_args = [];

		// Loop through allowed keys and sanitize.
		foreach ( $allowed_keys as $key => $sanitize_callback ) {
			if ( isset( $args[ $key ] ) ) {
				$sanitized_args[ $key ] = $sanitize_callback( $args[ $key ] );
			}
		}

		return $sanitized_args;
	}
  
	
	
} // ... Class MSWR_Plugin
