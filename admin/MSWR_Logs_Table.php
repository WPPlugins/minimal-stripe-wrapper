<?php
/*
 * The admin Transactions class
 */
 
namespace Webworkz\MSWR\Admin;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

use Webworkz\MSWR\MSWR_Database;


if ( !class_exists( 'MSWR_Logs_Table' ) ) {

  require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

	class MSWR_Logs_Table extends \WP_List_Table {

		public function __construct() {

			parent::__construct( 
				array( 'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			) );
			
			// --- Add Screen Options ---
			add_action( 'admin_head', function() {

		    $screen = get_current_screen();
		    
				// id is formulated by top-level-menu-slug . '_page_' . subpage-menu-slug
				if ( $screen && ( $screen->id === 'minimal-stripe_page_mswr-logs' ) ) {

					add_screen_option( 'per_page', [
						'label'   => 'Logs per page',
						'default' => 20,
						'option'  => 'logs_per_page',
					] );
				}
			} );
			
			add_filter( 'set-screen-option', function( $status, $option, $value ) {

				if ( $option === 'transactions_per_page' ) {
					return (int)$value; // Ensure it is saved as an integer
				}
			
				return $status;
			}, 10, 3 );			
			
			// add the hide/show columns option in 'screen options'
			add_filter( 'screen_settings', function ( $settings, $screen ) {

				$col_settings = '';
				if ( $screen->id === 'minimal-stripe_page_mswr-logs' ) {

/*
					// Get the current user's hidden columns
					$hidden_columns = get_user_meta( get_current_user_id(), 'manage_edit-mswr_transactions_columns_hidden', true );
					if ( !is_array( $hidden_columns ) ) {
						$hidden_columns = [];
					}
*/
					$hidden_columns = get_hidden_columns( get_current_screen() );
						
					// the columns we want to be able to hide. Must match the keys in get_columns()
//					$hideable_columns = [ 'payment_intent_id', 'surcharge', 'gateway', 'customer_ip', 'updated_at' ];
//					$hideable_columns = array_intersect_key( $this->get_columns(), array_flip( $hideable_columns ) );

					// can hide all columns except the checkbox column
					$hideable_columns = $this->get_columns();
					unset( $hideable_columns[ 'cb' ] );

					// Build the checkboxes UI
					$col_settings = '<fieldset class="metabox-prefs">';
					$col_settings .= '<legend>' . 'Columns' . '</legend>';
					foreach ( $hideable_columns as $key => $label ) {

						$checked = in_array( $key, $hidden_columns ) ? '' : 'checked="checked"';
						$col_settings .= 	'<label>';
						$col_settings .= 		'<input type="checkbox" class="hide-column-tog" name="hidden_columns[]" value="' . esc_attr( $key ) . '" ' . $checked . '>'; 
						$col_settings .= 		 esc_html( $label );
						$col_settings .= 	'</label>';
					}
					$col_settings .= '</fieldset>';
				}

				return $col_settings . $settings;
			}, 10, 2 );
			
		}

		/* override to remove the class 'fixed' from the table to allow columns to size themselves automatically */		
		public function get_table_classes() {
			
			$classes = parent::get_table_classes();
			
			// Remove 'fixed' from the classes array
			$classes = array_diff( $classes, [ 'fixed' ] );
			
			$classes[] = 'ww-notifications-table';
			
			return $classes;
		}

    function get_columns() {

			return 
				array(
//					'cb' 							=> '<input type="checkbox" />', // Checkbox column for bulk actions
					'session_id'		=> 'Session ID',
					'customer_ip'		=> 'User IP',
					'title'					=> 'Title',
					'data'					=> 'Content',
					'created_at'		=> 'Timestamp',								
				);
    }
    
    
		public function column_default( $item, $column_name ) {

			switch ( $column_name ) {
/*				
				case 'customer_email':
					$customer_email = !empty( $item[ $column_name ] ) ? $item[ $column_name ] : '-';
//			    $actions[ 'view' ] = '<a href="' . esc_url_raw( add_query_arg( array( 'action' => 'more', 'session_id' => $item[ 'session_id' ] ) ) ) . '">view</a>';
			    $actions[ 'delete' ] = '<a href="' . esc_url_raw( add_query_arg( array( 'action' => 'delete', 'transaction_id' => $item[ 'transaction_id' ] ) ) ) . '">delete</a>';
					return esc_html( $customer_email ) . ' ' .  $this->row_actions( $actions );	
*/
				case 'data':
					$value = json_encode( maybe_unserialize( $item[ $column_name ] ), JSON_PRETTY_PRINT );

					// truncate the (potentially long) value to 80 and provide a multi-line modal to show the entire value
					if ( strlen( $value ) > 80 ) {
						$trunc_value = substr( $value, 0, 30 );
//						$trunc_value = 'click to reveal value ...';
						return '<span>' . esc_html( $trunc_value ) . '</span>' .
									 '<span style="padding-left:10px; color:blue; cursor: pointer; text-decoration: underline;" onclick="mswr_showModal( event, ' . htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ) . ')">reveal ...</span>'; 
					}

					return esc_html( $value );
					
				case 'created_at':
					// convert the UTC timestamp to local time
					return esc_html( get_date_from_gmt( $item[ $column_name ], 'Y-m-d H:i:s' ) );
					
				case 'session_id':
				case 'customer_ip':
				case 'title':
				case 'created_at':
				  return esc_html( $item[ $column_name ] );

				default:
					mswr_error_log( 'Unknown column in logs table ', $column_name );
				  return esc_html( json_encode( $item ) ); // For debugging unknown columns
			}
		}
		
		
		// ----------------------------------------------------------
/*
    function column_cb( $item ) {
        return sprintf( '<input type="checkbox" name="id[]" value="%s" />', $item[ 'transaction_id' ] );
    }
    
		public function get_bulk_actions() {
			return [
				'bulk-delete' => 'Delete',
			];
		}
*/		
		/*
		 * All columns are sortable except the cb col
		 */
		public function get_sortable_columns() {

			$sortable_columns = [ 
				'session_id'		=> [ 'session_id', false ],
				'customer_ip'		=> [ 'customer_ip', false ],
				'title'					=> [ 'title', false ],
				'created_at'		=> [ 'created_at', false ],			
			];			
			
			return $sortable_columns;
		}
		
		// Add a nonce to the sortable column links
		public function column_headers( $columns ) {
			
			$columns = parent::column_headers( $columns );

			foreach ( $columns as $column_id => $column_name ) {
				if ( isset( $this->get_sortable_columns()[ $column_id ] ) ) {
					$columns[ $column_id ] = add_query_arg( 
						'nonce', 
						wp_create_nonce( 'sortable_column_nonce_' . $column_id ), // Create nonce based on the column id
						$columns[ $column_id ]
					);
				}
			}

			return $columns;
		}

		/*
		*/
    function prepare_items() {
			global $wpdb;
 
			// Define column headers
			$columns = $this->get_columns(); 			// Get the columns defined in get_columns()
	    $hidden   = get_hidden_columns( get_current_screen() ); // Get user preferences
	    $sortable = $this->get_sortable_columns();

			// Set column headers
			$this->_column_headers = array( $columns, $hidden, $sortable );

			// Handle pagination (if needed later)
	    $per_page = absint( get_user_option( 'logs_per_page' ) ?: 20 );
			$current_page = $this->get_pagenum(); // Get the current page number
			
			// can ignore warings. no data is changed by re-ordering the columns, nonce not required
			// sanitized and unslashing handled
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	    $orderby = ( isset( $_GET[ 'orderby' ] ) && array_key_exists( $_GET[ 'orderby' ], $sortable ) ) ? $_GET[ 'orderby' ] : 'created_at'; // Default order by 'id'
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$order = ( isset( $_GET['order'] ) && strtolower( $_GET['order'] ) === 'asc' ) ? 'ASC' : 'DESC';
	    
			$args = [ 
				'limit' => $per_page,
				'offset' => ( $current_page - 1 ) * $per_page,
				'orderby' => $orderby . ' ' . $order,
		 	];
		 	
			$total_items = MSWR_Database::get_logs_count( $args ); // Total number of items

			// Paginate the results
			$this->items = MSWR_Database::get_logs( $args ); 
			
			// Set pagination args
			$this->set_pagination_args(
				array( 'total_items' => $total_items,
							 'per_page' => $per_page,
							 'total_pages' => ceil( $total_items / $per_page ),
						 )
			);
  	}
  	
  	/*
  		Display the main table or perform table actions; show 'add', show 'edit', perform 'del'
  	*/
		function display() {
			
			if ( !current_user_can( 'manage_options' ) )
				wp_die( 'Restricted access.', 'Error' );
/*
			// check for actions
			if ( isset( $_REQUEST[ 'action' ] ) ) {

				switch( $_REQUEST[ 'action' ] ) {
					
					case 'delete':
						if ( isset( $_REQUEST[ 'transaction_id' ] ) ) {
							MSWR_Database::delete_transactions( [ 'transaction_id' => $_REQUEST[ 'transaction_id' ] ] );	// delete a single row
						}
						break;
												
					case 'bulk-delete':
						if ( isset( $_REQUEST[ 'id' ] ) && is_array( $_REQUEST[ 'id' ] ) ) {
							MSWR_Database::delete_transactions( $_REQUEST[ 'id' ] );	// delete multiple rows
						}
						break;
				}
				wp_redirect( wp_get_referer() );
				exit;
			}
			else 
*/						
			{
				// no actions, render the transactions page
				?>
			    <div class="wrap">
			      <h1 class="wp-heading-inline">Log History</h1>
			      
			      <hr class="wp-header-end">
			      <p>Hint: Use 'Screen Options' to show/hide columns</p>

			      <form method="get">
		    	    <?php
		 			      parent::display();
				      ?>

							<!-- Modal Overlay -->
							<div id="mswr-modal-overlay">
								<div id="mswr-modal">
									<pre id="mswr-modal-text"></pre>
								</div>
							</div>

				    </form>
			    </div>
				<?php		
			}
		}
		
	} // ... class MSWR_Logs_Table
} // ... if ( !class_exists( ... )

