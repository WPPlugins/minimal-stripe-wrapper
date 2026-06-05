<?php
/*
 * The admin Transactions class
 */
 
namespace Webworkz\MSWR\Admin;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

use Webworkz\MSWR\MSWR_Database;


if ( !class_exists( 'MSWR_Transactions_Table' ) ) {

  require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

	class MSWR_Transactions_Table extends \WP_List_Table {
		
		public static function plugins_loaded(): void {

			// CSV download routed through admin-post.php so it never hits the
			// list-table page render (avoids the bulk-action nonce collision).
			add_action( 'admin_post_mswr_download_csv', [ self::class, 'handle_download_csv' ] );
		}

		public static function handle_download_csv(): void {

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Restricted access.' );
			}

			if ( ! isset( $_GET[ '_wpnonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ '_wpnonce' ] ) ), 'mswr_download_csv' ) ) {
				wp_die( 'Security check failed' );
			}

			// JMS 9/6/25 - filename changed so that date appears first so directory listing will appear chronologically 
			$filename = gmdate( 'Ymd-His' ) . '_mswr_transactions' . '.csv';

			// Initialize the filesystem
			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once( ABSPATH . 'wp-admin/includes/file.php' );
				WP_Filesystem();
			}

			// Define your headers
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

			// Create a temporary file for output - WP best practice
			$temp_file = wp_tempnam( $filename );
			if ( false === $temp_file ) {
				wp_die( 'Failed to create temporary file for CSV download' );
			}

			// Column keys, minus the checkbox col. Static method, so use an instance for get_columns().
			$instance = new self();
			$columns = array_keys( array_diff_key( $instance->get_columns(), [ 'cb' => '' ] ) );
			$csv_content = '';

			// Fetch data from your table
			$query_args = [ 'orderby' => 'created_at DESC' ];
			$rows = MSWR_Database::get_transactions( $query_args );

			/*
			 * neutralize spreadsheet formula injection + RFC-4180 quoting
			 */
			$escape_csv = function ( $field ) {

				$field = (string) $field;
				if ( $field !== '' && strpbrk( $field[0], "=+-@\t\r" ) !== false ) {
					$field = "'" . $field;
				}

				// RFC-4180 quoting: wrap in quotes, double any internal quotes
				return '"' . str_replace( '"', '""', $field ) . '"';
			};

			// header row
			$csv_content .= implode( ',', array_map( $escape_csv, $columns ) ) . "\n";

			// Output CSV rows
			foreach ( $rows as $row ) {

				// Re-order the columns to match the admin table (not the database)
				$line = [];
				foreach ( $columns as $column ) {
					$line[] = $escape_csv( isset( $row[ $column ] ) ? $row[ $column ] : '' );
				}

				$csv_content .= implode( ',', $line ) . "\n";
			}

			// Write content to the temporary file using WP_Filesystem
			$wp_filesystem->put_contents( $temp_file, $csv_content, FS_CHMOD_FILE );

			// Read the content and output it
			$file_contents = $wp_filesystem->get_contents( $temp_file );
			
			// CSV is a file download, not HTML — output raw. esc_html would entity-encode the quotes.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file stream, not HTML context; content is RFC-4180 quoted and formula-escaped above.
			echo $file_contents;			

			// Delete the temporary file
			$wp_filesystem->delete( $temp_file );

			exit;
		}

		public function __construct() {

			parent::__construct( 
				array( 'singular' => 'transaction',
				'plural'   => 'transactions',
				'ajax'     => false,
			) );
			
			// --- Add Screen Options ---
			add_action( 'admin_head', function() {

		    $screen = get_current_screen();
		    
//		    error_log( 'screen = ' . print_r( $screen, true ) );

				// id is formulated by top-level-menu-slug . '_page_' . subpage-menu-slug
				if ( $screen && ( $screen->id === 'minimal-stripe_page_mswr-transactions' ) ) {

					add_screen_option( 'per_page', [
						'label'   => 'Transactions per page',
						'default' => 20,
						'option'  => 'transactions_per_page',
					] );
				}
			} );
			
			// add the hide/show columns option in 'screen options'
			add_filter( 'screen_settings', function ( $settings, $screen ) {

				if ( $screen->id === 'minimal-stripe_page_mswr-transactions' ) {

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
					$settings .= '<fieldset class="metabox-prefs">';
					$settings .= '<legend>' . 'Columns' . '</legend>';
					foreach ( $hideable_columns as $key => $label ) {

						$checked = in_array( $key, $hidden_columns ) ? '' : 'checked="checked"';
						$settings .= 	'<label>';
						$settings .= 		'<input type="checkbox" class="hide-column-tog" name="hidden_columns[]" value="' . esc_attr( $key ) . '" ' . $checked . '>'; 
						$settings .= 		 esc_html( $label );
						$settings .= 	'</label>';
					}
					$settings .= '</fieldset>';
				}

				return $settings;
			}, 10, 2 );
	
		}

		/*
		 * Add the CSV download button
		 */		
		public function extra_tablenav( $which ) {
			if ( $which === 'top' ) {

				// we are not processing a form or modifying any data.. ignore the warning
				// phpcs:disable WordPress.Security.NonceVerification.Recommended
				
				// it should always be set, but lets keep phpcs happy
				if ( !isset( $_REQUEST[ 'page' ] ) )
					return;

				$download_url = add_query_arg( [
					'action'    => 'mswr_download_csv',
					'_wpnonce'  => wp_create_nonce( 'mswr_download_csv' )
				], admin_url( 'admin-post.php' ) );

				// JMS 9/6/25 : float added to make sure button appears on the left of the screen even with pagination active
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				echo '<a style="float: left;" href="' . esc_url( $download_url ) . '" class="button">Download CSV</a>';
			}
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
					'cb' 								=> '<input type="checkbox" />', // Checkbox column for bulk actions
					'customer_email'		=> 'Email',
					'user'							=> 'User',
					'session_id'				=> 'Session ID',
					'payment_intent_id' => 'Payment Intent ID',
					'amount'						=> 'Amount',
					'surcharge'					=> 'Surcharge',
					'currency'					=> 'Currency',
					'status'						=> 'Status',
					'gateway'						=> 'Gateway',
					'customer_ip'				=> 'User IP',
					'user_meta'					=> 'Meta',
					'created_at'				=> 'Created',								
					'updated_at'				=> 'Updated',								
				);
    }
    
    
		public function column_default( $item, $column_name ) {

			switch ( $column_name ) {
				case 'customer_email':
					$nonce = wp_create_nonce( 'bulk-' . $this->_args[ 'plural' ] );
					$customer_email = !empty( $item[ $column_name ] ) ? $item[ $column_name ] : '-';
			    $actions[ 'delete' ] = '<a href="' . 
			    	esc_url_raw( 
				    	add_query_arg( 
				    		array( 'action' => 'delete', 
				    					 'transaction_id' => $item[ 'transaction_id' ],
				    					 '_wpnonce' => $nonce ) 
				    	)
				    ) . '">delete</a>';
					return esc_html( $customer_email ) . ' ' .  $this->row_actions( $actions );	
					
				case 'user':
		    	$wp_user = get_user_by( 'email', $item[ 'customer_email' ] );
					return ( $wp_user ? esc_html( $wp_user->display_name ) : '-' );

				case 'session_id':
				case 'payment_intent_id':
				case 'amount':
				case 'surcharge':
				case 'currency':
				case 'status':
				case 'gateway':
				case 'customer_ip':
				  return esc_html( $item[ $column_name ] );
				  
				case 'created_at':
				case 'updated_at':
					return esc_html( get_date_from_gmt( $item[ $column_name ], 'Y-m-d H:i:s' ) );
				

				case 'user_meta':
					$user_meta = maybe_unserialize( $item[ $column_name ] );
					$value = $user_meta;
					if ( is_array( $user_meta ) ) {
						$a = '';
						foreach( $user_meta as $key => $value ) {
							if ( !empty( $a ) )
								$a .= ', ';
							$a .= $key . ' = ' . $value;
						}
						return esc_html( $a );
					}
				  return esc_html( $user_meta );

				default:
					mswr_error_log( 'Unknown column in transaction table ', $column_name );
				  return esc_html( json_encode( $item ) ); // For debugging unknown columns
			}
		}
		
		
		// ----------------------------------------------------------

    function column_cb( $item ) {
        return sprintf( '<input type="checkbox" name="id[]" value="%s" />', $item[ 'transaction_id' ] );
    }
    
		public function get_bulk_actions() {
			return [
				'bulk-delete' => 'Delete',
			];
		}
		
		/*
		 * All columns are sortable except the cb & user col
		 */
		public function get_sortable_columns() {
			
			$sortable_columns = [];
			foreach( $this->get_columns() as $col => $value ) {
				if ( !in_array( $col, [ 'cb', 'user' ] ) )
					$sortable_columns[ $col ] = $value;
			}
			
			return $sortable_columns;
		}
		

		/*
		*/
    function prepare_items() {
			global $wpdb;
			
			// suppress phpcs warnings. nonce is checked for form sumbission in display())
 
			// Define column headers
			$columns = $this->get_columns(); 			// Get the columns defined in get_columns()
	    $hidden   = get_hidden_columns( get_current_screen() ); // Get user preferences
	    $sortable = $this->get_sortable_columns();

			// Set column headers
			$this->_column_headers = array( $columns, $hidden, $sortable );

			// Handle pagination (if needed later)
	    $per_page = absint( get_user_option( 'transactions_per_page' ) ?: 20 );
			$current_page = $this->get_pagenum(); // Get the current page number

			// can ignore warings. no data is changed by re-ordering the columns, nonce not required
			// sanitized and unslashing handled
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	    $orderby = ( isset( $_REQUEST[ 'orderby' ] ) && array_key_exists( $_REQUEST[ 'orderby' ], $sortable ) ) ? $_REQUEST[ 'orderby' ] : 'transaction_id'; // Default order by 'id'
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$order = ( isset( $_REQUEST['order'] ) && strtolower( $_REQUEST['order'] ) === 'asc' ) ? 'ASC' : 'DESC';

			$args = [ 
				'limit' => $per_page,
				'offset' => ( $current_page - 1 ) * $per_page,
				'orderby' => $orderby . ' ' . $order,
		 	];
		 	
		 	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		 	$search_term = isset( $_REQUEST[ 's' ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ 's' ] ) ) : '';
			if ( !empty( $search_term ) )
				$args[ 'search' ] = $search_term;

			$total_items = MSWR_Database::get_transaction_count( $args ); // Total number of items

			// Paginate the results
			$this->items = MSWR_Database::get_transactions( $args ); 
			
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
				
			// if this is being displayed as a result of a table 'action', this must be a form submission... check the nonce.
			// possible actions are 'action' (bulk-action and row delete) and 's' (search)
			// WP_List_Table adds a _wpnonce field with top_nav called 'bulk-transactions' we use this nonce to validate all the table actions
			if ( isset( $_REQUEST[ 'action' ] ) || isset( $_REQUEST[ 's' ] ) ) {
			
				check_admin_referer( 'bulk-' . $this->_args[ 'plural' ] );
			}
			
			// check for actions
			// 'action' will be set if this page load is the result of the form submit... 
			if ( isset( $_REQUEST[ 'action' ] ) ) {
				

				switch( $_REQUEST[ 'action' ] ) {
					
					case 'delete':
						if ( isset( $_REQUEST[ 'transaction_id' ] ) ) {
							MSWR_Database::delete_transactions( [ 'transaction_id' => absint( wp_unslash( $_REQUEST[ 'transaction_id' ] ) ) ] );	// delete a single row
						}
						wp_safe_redirect( wp_get_referer() );
						exit;
												
					case 'bulk-delete':
						if ( isset( $_REQUEST[ 'id' ] ) && is_array( $_REQUEST[ 'id' ] ) ) {
			        $transaction_ids = array_map( 'absint', wp_unslash( $_REQUEST[ 'id' ] ) );
							MSWR_Database::delete_transactions( $transaction_ids );	// delete multiple rows
						}
						wp_safe_redirect( wp_get_referer() );
						exit;
				}
			}
			?>
		    <div class="wrap">
		      <h1 class="wp-heading-inline">Transactions</h1>
		      
		      <?php
    			if ( !empty( $_REQUEST[ 's' ] ) ) {
						?>
						<span class="subtitle">
							Showing search results for: <strong><?php echo esc_html( sanitize_text_field( wp_unslash( $_REQUEST[ 's' ] ) ) ); ?></strong>
						</span>
						<?php      				
    			}
		      ?>
		      <hr class="wp-header-end">
		      <p>Hint: Use 'Screen Options' to show/hide columns</p>

		      <form method="get">
		      	
	    	    <?php
	    	    	// add required query args into the submitted GET request
//		    	    	if ( isset( $_GET[ 'search' ] ) )
//										echo '<input type="hidden" name="' . 'search' . '" value="' . esc_attr( $_GET[ 'search' ] ) . '">';
	    	    	if ( isset( $_REQUEST[ 'page' ] ) )
									echo '<input type="hidden" name="' . 'page' . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $_REQUEST[ 'page' ] ) ) ) . '">';

				      // Render the search box and WP_List_Table
				      $this->search_box( 'Search Any Column', 'name' );
	 			      parent::display();
			      ?>
			    </form>
		    </div>
			<?php		
		}
		
	} // ... class MSWR_Transaction_Table
} // ... if ( !class_exists( ... )

