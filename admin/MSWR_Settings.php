<?php
/**
 * Renders the list screen for Settings menu 
 */

namespace Webworkz\MSWR\Admin;


if ( ! defined( 'WPINC' ) ) {
  die;
}

class MSWR_Settings {
	
	public static function init() {
		
		MSWR_Stripe_settings_Tab::init();
		
		
	}


// ================ Render the tabs =====================
	
	private static function get_settings_tabs(): array {

		$tabs = [
			'stripe' => [
				'label'    => __( 'Stripe', 'minimal-stripe-wrapper' ),
				'callback' => [ MSWR_Stripe_Settings_Tab::class, 'render' ],
			],
		// ... existing tabs
		];

		/**
		* Allow extensions (e.g. POLi) to register extra tabs.
		*
		* Each tab should be an array: [
		*   'label'    => string,
		*   'callback' => callable|null, // optional if you use the action render pattern below
		* ].
		*/
		$tabs = apply_filters( 'mswr_settings_tabs', $tabs );

		return $tabs;
	}

	/*
	 * Render the Settings (with tabs)
	 */
  public static function render(): void {

    $tabs = self::get_settings_tabs();
    
    // default to the first tab
    $default_tab = !empty( $tabs ) ? array_keys( $tabs )[ 0 ] : '';
  	
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Safe view-only use of $_GET parameters
    $current_tab = sanitize_text_field( wp_unslash( $_GET[ 'tab' ] ?? $default_tab ) );

    echo '<div class="wrap">';
    echo '<h1>' . esc_html__( 'Minimal Stripe Wrapper Settings', 'minimal-stripe-wrapper' ) . '</h1>';

    echo '<h2 class="nav-tab-wrapper">';
    
    foreach ( $tabs as $slug => $tab_spec ) {

	    self::settings_tab_link( $slug, $tab_spec[ 'label' ], $current_tab === $slug );
    }
    echo '</h2>';
    
		if ( $current_tab && isset( $tabs[ $current_tab ] ) ) {
			
			$tab_renderer = $tabs[ $current_tab ][ 'callback' ] ?? null;
			
			if ( is_callable( $tab_renderer ) )
				call_user_func( $tab_renderer );
		}
    
    echo '</div>';
  }

  protected static function settings_tab_link( string $slug, string $label, bool $active ): void {
  	
    $url = admin_url( 'admin.php?page=mswr-settings&tab=' . $slug );
    $class = $active ? 'nav-tab nav-tab-active' : 'nav-tab';
    echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</a>';
  }
  
  
  
  
} 
