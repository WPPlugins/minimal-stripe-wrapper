<?php
/*
 * Possible args and their default values
 * 
  
 	 arg									default												note	
	'amount'																						Amount is specifed in cents eg. $123.05 will be 12305						** REQUIRED **
	'currency'						usd														Must be a valid Stripe currency code
	'email'																							If blank, user must fill in email at Stripe Checkout
	'label'								Pay With Stripe								The button label
	'product' 			=> 		'Payment'											Will appear on the Stripe Checkout desribing the purchase
	'quantity' 			=> 		1
	'success_url' 	=> 		'home_url/payment-success'		Default is set in plugin settings, can be overriden here
  'cancelled_url' => 		'home_url/payment-cancelled'	Default is set in plugin settings, can be overriden here
  'user_meta'			=> 		''														Used to identify the transaction throughout the payment process ** OPTIONAL **
  
*/

namespace Webworkz\MSWR;

use Webworkz\MSWR\Admin\MSWR_Stripe_Settings_Tab;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}



class MSWR_Shortcode_Button {
	
	function __construct() {
	}


	/*
	 * Extract data-params from the target html element (class='mswr-stripe-payment')
	 */
	function extract_data_params( $html ) {

		// Create a new DOMDocument instance
		$dom = new \DOMDocument();
		libxml_use_internal_errors( true ); // Suppress any HTML warnings
		$dom->loadHTML( $html );

		// Use XPath to find the <button> with the class "mswr-stripe-payment"
		$xpath = new \DOMXPath( $dom );
		$elements = $xpath->query( '//button[contains(@class, "mswr-stripe-payment")]' );

		// Check if we found the button
		$data_params = null;
		foreach ( $elements as $element ) {
			
			if ( $element->hasAttribute( 'data-params' ) ) {
				$data_params = $element->getAttribute( 'data-params' );
				break;
			}
		}

		return $data_params;
	}
	
	/*
	 * Add the extracted data-params if the supplied target element (class='mswr-stripe-payment') doesn't have it
	 * Return false if the target element is missing
	 */
	function add_data_params_if_missing( $html, $data_params ) {

		// Create a new DOMDocument instance
		$dom = new \DOMDocument();
		libxml_use_internal_errors( true ); // Suppress any HTML warnings
		$dom->loadHTML( $html );

		// Use XPath to find the <button> with the class "mswr-stripe-payment"
		$xpath = new \DOMXPath( $dom );
    $elements = $xpath->query('//*[@class and contains(concat(" ", normalize-space(@class), " "), " mswr-stripe-payment ")]');

		if ( !isset( $elements ) || count( $elements ) == 0 ) 
			return false;

		foreach ( $elements as $element ) {

			// If the button doesn't have a data-params attribute, add it
			if ( !$element->hasAttribute( 'data-params' ) && $data_params ) {

//		    mswr_log_event( 'Shortcode Error: Missing attribute data-params in shortcode $html, inserting default data-params', json_encode( $data_params ) );
				$element->setAttribute( 'data-params', $data_params );
			}
		}

		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		$html = '';
		foreach ( $body->childNodes as $node ) {
			$html .= $dom->saveHTML( $node );
		}

		// Save and return the modified HTML
		return $html;
	}	


	function get_mswr_shortcode_html( $default_html ) {
		
//		error_log( 'html before filter = ' . $default_html );
		
		$data_params = $this->extract_data_params( $default_html );
//		error_log( 'data-params = ' . print_r( $data_params, true ) );

		/**
		 * Allows developers flexibility to provide custom html, eg. using an <a href=.. element instead of the default button
		 *
		 * The final html element must include: class="mswr-stripe-payment" and the data-params attributes as provided in the default $html
		 *
		 */    
		$html = apply_filters( 'mswr_shortcode_html', $default_html );
		
		// bail early if filter hasn't changed the default
		if ( $html === $default_html )
			return $html;

		// Define allowed HTML elements and attributes.
		$allowed_html = [
			'a' => [
				'href' => [],
				'class' => [],
				'id' => [],
				'style' => [],			
				'data-params' => [],
			],
			'button' => [
				'type' => [],
				'class' => [],
				'id' => [],
				'style' => [],			
				'data-params' => [],
			],
			'div' => [
				'class' => [],
				'id' => [],
				'style' => [],			
			],
			'span' => [
				'class' => [],
				'id' => [],
				'style' => [],			
			],
		];

		// Sanitize the filtered HTML.
		$html = wp_kses( $html, $allowed_html );
		
//		error_log( 'html after filter = ' . $html );
		
		
		$html = $this->add_data_params_if_missing( $html, $data_params );

//		error_log( 'html after adding d-p = ' . $html );
		
		if ( !$html ) {

	    mswr_log_event( 'Shortcode Error: Missing class "mswr-stripe-payment" in $html, resorting to default html.', esc_html( $default_html ) );
			return $default_html;			
		}
		else {
			
	    mswr_log_event( 'HTML after filtering', esc_html( $html ) );
			return $html;
		}
	}


	/*
	 * Get the 'button' html 
	 */
	function html( $atts ) {
		
//		error_log( 'shortcode atts = ' . print_r( $atts, true  ) );
		
		$label = $atts[ 'label' ] ?? 'Pay Now';		
		$no_wrap = isset( $atts[ 'block-nowrap' ] ) ? true : false;

    $default_atts =
			[	'amount' => '',	
				'currency' => 'usd',
				'email' => '',
				'product' => 'Product',
				'quantity' => '1',
				'success_url' => MSWR_Stripe_Settings_Tab::get_stripe_success_url(), 
				'cancelled_url' => MSWR_Stripe_Settings_Tab::get_stripe_cancelled_url(), 
				'user_meta' => '',
			];
			
    $params = shortcode_atts( $default_atts, $atts );
  
		// Encode parameters as JSON
		$json_params = wp_json_encode( $params, JSON_UNESCAPED_SLASHES );
		
		ob_start();
		?>
		<div class="mswr-button-wrap">
			<button class="mswr-stripe-payment" data-params='<?php echo esc_attr( $json_params ); ?>'><?php echo esc_html( $label ); ?></button>
		</div>
		<?php
		
		$html = ob_get_clean();

//		error_log( 'shortcode html = ' . $html );
				
//    $default_html = $no_wrap ? '' : '<div class="mswr-button-wrap">';
//		$default_html .= '<button class="mswr-stripe-payment" data-params=\'' . esc_attr( $json_params ) . '\'>' . esc_html( $label ) . '</button>';
//    $default_html .= $no_wrap ? '' : '</div>';
		
		return $this->get_mswr_shortcode_html( $html );
	}
	
	
} // class MSWR_Shortcode_Button ...
	
