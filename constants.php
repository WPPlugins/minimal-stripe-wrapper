<?php

/**

  Minimal Stripe Wrapper - constants.php
  
  	- Constants
  
**/

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( !defined( 'MSWR_VERSION' ) )	define ( 'MSWR_VERSION', '1.1.8' );

// The database prefix. used for db cleanup on uninstalling 
if ( !defined( 'MSWR_ADMIN_PREFIX' ) )	define ( 'MSWR_ADMIN_PREFIX', 'mswr-' );

if ( !defined( 'MSWR_DELETE_LOGS_CRON' ) )	define ( 'MSWR_DELETE_LOGS_CRON', 'mswr_delete_old_logs' );



// The transactions table
if ( !defined( 'MSWR_TRANSACTIONS_TABLE' ) )	define ( 'MSWR_TRANSACTIONS_TABLE', 'mswr_transactions' );

// The log table
if ( !defined( 'MSWR_LOGS_TABLE' ) )	define ( 'MSWR_LOGS_TABLE', 'mswr_log' );



