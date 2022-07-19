<?php
/*
 * Plugin Name: WooCommerce - HBL Pay
 * Plugin URI: https://www.hbl.com/internetpaymentgateway
 * Description: Collect payment from multiple payment gateway on your store.
 * Author: HBL
 * Author URI: https://hbl.com
 * Version: 1.2.7
 * Requires at least: 5.6
 * Tested up to: 5.9
 * WC requires at least: 5.1
 * WC tested up to: 6.1.1
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *

/*
 * This action hook registers our PHP class as a WooCommerce payment gateway
 */
//error_reporting(1);

//Receiving Data On Return URL Start
add_action( 'rest_api_init', 'mark_status_completed');
function mark_status_completed()
{
	register_rest_route('hblpay_response/v1','checkout',array(
		'methods' => WP_REST_SERVER::READABLE,
		'callback' => 'hblpay_response_result'
	));
}

//hook for page creation at the time of plugin activation for cancel order---------------MZ
 register_activation_hook(__FILE__, 'add_page_cancel_order');
 //function for page creation-------------------------MZ
function add_page_cancel_order()
{
	//$cards=get_card_token(get_current_user_id());
   $post_details = array(
  'post_title'    => 'Order Cancelled',
  'post_content'  => '',
  'post_status'   => 'publish',
  'post_author'   => 1,
  'post_type' => 'page'
   );
   wp_insert_post( $post_details );
}
//-----------------on deactivation of  plugin delete a page----------------//
register_deactivation_hook( __FILE__, 'delete_page_cancel_order' );
function delete_page_cancel_order() {

    global $wpdb;

    $wpdb->query("DELETE FROM " . $wpdb->prefix . "posts WHERE post_name = 'order-cancelled'");

}
//---------------end of deactivation--------------------------//
function hblpay_response_result()
{
	if(isset($_GET['data']))
	{
		$redirection_url = '';
		$admin_settings = WC()->payment_gateways->payment_gateways()['hblpay']->settings;
		$dec_key = $admin_settings['private_key'];
		$dec_key = str_replace("-----BEGIN RSA PRIVATE KEY-----","-----BEGIN RSA PRIVATE KEY-----\n",$dec_key);
		$dec_key = str_replace("-----END RSA PRIVATE KEY-----","\n-----END RSA PRIVATE KEY-----",$dec_key);


		$encryptedData = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
		$encryptedData = str_replace("data=", "", $encryptedData);
		$url_params = decryptData($encryptedData, $dec_key);

		if($url_params === '')
		{
			$redirection_url = '/checkout/order-cancelled?data='.encodeString('Your Order is cancelled. Please Try again later.');
			// wp_safe_redirect( $admin_settings['return_url'] . $redirection_url, 301 );
			wp_safe_redirect( home_url() . $redirection_url, 301 );
			exit;
		}

		parse_str($url_params,$paramArray);


		$order_message = '';
		$order = wc_get_order($paramArray['ORDER_REF_NUMBER']);
		$order_data = $order->get_data();
		$orstat = $order_data['status'];

		if($orstat != 'pending')
		{
			$paramArray['RESPONSE_MESSAGE'] = 'You are not authorized to process this order';
			$redirection_url = '/checkout/order-cancelled?cusdata='.encodeString('RESPONSE_MESSAGE='.$paramArray['RESPONSE_MESSAGE'] . '&ORDER_REF_NUMBER='. $paramArray['ORDER_REF_NUMBER'] .'&RESPONSE_CODE='.$paramArray['RESPONSE_CODE']);

			wp_safe_redirect( home_url() . $redirection_url, 301 );
			exit;
		}

		if($paramArray['RESPONSE_CODE'] == '100' || $paramArray['RESPONSE_CODE'] == '0' || $paramArray['RESPONSE_CODE'] == '300' || $paramArray['RESPONSE_CODE'] == '00')
        {
            if($paramArray['ORDER_REF_NUMBER'])
            {
                mark_order_completed($paramArray['ORDER_REF_NUMBER'], $paramArray['RESPONSE_MESSAGE']);
            }

            $redirection_url = '/checkout/order-received?cusdata='.encodeString('RESPONSE_MESSAGE='.$paramArray['RESPONSE_MESSAGE'] . '&ORDER_REF_NUMBER='. $paramArray['ORDER_REF_NUMBER'] .'&RESPONSE_CODE='.$paramArray['RESPONSE_CODE']);
        }
		else if ($paramArray['RESPONSE_CODE'] == '481')
		{
			mark_order_hold($paramArray['ORDER_REF_NUMBER'], $paramArray['RESPONSE_MESSAGE']);

			$redirection_url = '/checkout/order-cancelled?cusdata='.encodeString('RESPONSE_MESSAGE='.$paramArray['RESPONSE_MESSAGE'] . '&ORDER_REF_NUMBER='. $paramArray['ORDER_REF_NUMBER'] .'&RESPONSE_CODE='.$paramArray['RESPONSE_CODE']);
		}
        else
        {
            if(isset($paramArray['ORDER_REF_NUMBER']) && $paramArray['ORDER_REF_NUMBER'] != null && $paramArray['ORDER_REF_NUMBER'] != '')
            {
                mark_order_cancelled($paramArray['ORDER_REF_NUMBER'], 'Order is Cancelled');
            }

        	 $redirection_url ='/order-cancelled?cusdata='.encodeString('RESPONSE_MESSAGE='.$paramArray['RESPONSE_MESSAGE'] . '&ORDER_REF_NUMBER='. $paramArray['ORDER_REF_NUMBER'] .'&RESPONSE_CODE='.$paramArray['RESPONSE_CODE'] );
        }


		$decrypted_string = $url_params;

		 // wp_safe_redirect( $admin_settings['return_url'] . $redirection_url, 301 );
		 wp_safe_redirect( home_url() . $redirection_url, 301 );
		 exit;

		return 'success';
	}

	return 'Error';
}

add_filter( 'woocommerce_endpoint_order-received_title', 'thank_you_title' );
function thank_you_title($old_title)
{
	$encodedStr = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);

	$str_params = strpos($encodedStr, 'cusdata=');

	if($str_params === 0)
	{
		$encodedStr = str_replace("cusdata=", "", $encodedStr);
		$items = decodeString($encodedStr);
		parse_str($items, $paramArray);

		if($paramArray['RESPONSE_CODE'] == '')
		{
			return 'Order cancelled';
		}
		else
		{
			return 'Order received';
		}
	}
	else
	{
		return 'Order received';
	}
}

add_filter( 'woocommerce_thankyou_order_received_text', 'thank_you_title_modify', 20, 2 );
function thank_you_title_modify()
{
	$encodedStr = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
	$str_params = strpos($encodedStr, 'cusdata=');
	//echo $str_params;
	if($str_params === 0)
	{

		$encodedStr = str_replace("cusdata=", "", $encodedStr);
		$items = decodeString($encodedStr);
		parse_str($items, $paramArray);

		if($paramArray['RESPONSE_CODE'] === '')
		{
			return $paramArray['RESPONSE_MESSAGE'] . '<form action="'.home_url().'"><input type="submit" value="Return To Home" /></form>';
		}
		else
		{
			return $paramArray['RESPONSE_MESSAGE'] . 'Your order number is ' .$paramArray['ORDER_REF_NUMBER'] . '<form action="'.home_url().'"><input type="submit" value="Return To Home" /></form>';
		}
	}
	else
	{
		return 'Thank you. Your order has been received.' . '<form action="'.home_url().'"><input type="submit" value="Return To Home" /></form>';
	}
}


				//------------------------add page cancel order-------------------------//

//content for car management page--------------------MZ
function content_for_cancel_order( $content ) {

	$encodedStr = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
	$str_params = strpos($encodedStr, 'cusdata=');
	//echo $str_params;
	if($str_params === 0)
	{

		$encodedStr = str_replace("cusdata=", "", $encodedStr);
		$items = decodeString($encodedStr);
		parse_str($items, $paramArray);

			if($paramArray['RESPONSE_CODE'] === '')
		{
			return $paramArray['RESPONSE_MESSAGE'] . '<form action="'.home_url().'"><input type="submit" value="Return To Home" /></form>';
		}
		else
		{
			return $paramArray['RESPONSE_MESSAGE'] . '. Your order number is ' .$paramArray['ORDER_REF_NUMBER'] . '<form action="'.home_url().'"><input type="submit" value="Return To Home" /></form>';
		}
	}

		return $content;
}//end of function placing content

 add_filter( 'the_content', 'content_for_cancel_order' );


					//----------------------end of page creation ---------------------------//

function mark_order_completed( $order_id, $note )
{
    $order = wc_get_order( $order_id );

	$order_data = $order->get_data();
	$order_status = $order_data['status'];

	if($order_status === 'pending')
	{
		$order->update_status( 'processing' );
		$order->add_order_note($note);
	}
}

function mark_order_cancelled( $order_id, $note )
{
    $order = wc_get_order( $order_id );

	$order_data = $order->get_data();
	$order_status = $order_data['status'];

	if($order_status === 'pending')
	{
		$order->update_status( 'cancelled' );
		$order->add_order_note($note);
	}
}

function mark_order_hold( $order_id, $note )
{
    $order = wc_get_order( $order_id );

	$order_data = $order->get_data();
	$order_status = $order_data['status'];

	if($order_status === 'pending')
	{
		$order->update_status( 'on-hold' );
		$order->add_order_note($note);
	}
	// else
	// {
		// $order->add_order_note('You are not authorized to process this order');
	// }
}
//Receiving Data On Return URL End

// add_action( 'woocommerce_checkout_order_processed', 'is_express_delivery',  1, 1  );
// function is_express_delivery( $order_id )
// {

   // $order = new WC_Order( $order_id );
   // //something else

// }

add_action( 'wp_enqueue_scripts', 'my_scripts' );
function my_scripts()
{
	//wp_enqueue_script('hblpay.js');
}

add_filter( 'woocommerce_payment_gateways', 'hblpay_add_gateway_class' );
function hblpay_add_gateway_class( $gateways )
{
	$gateways[] = 'WC_HblPay_Gateway'; // your class name is here
	return $gateways;
}

/*
 * The class itself, please note that it is inside plugins_loaded action hook
 */
add_action( 'plugins_loaded', 'hblpay_init_gateway_class' );
function hblpay_init_gateway_class()
{

	class WC_HblPay_Gateway extends WC_Payment_Gateway
	{

 		/**
 		 * Class constructor, more about it in Step 3
 		 */
 		public function __construct()
		{

			$this->id = 'hblpay'; // payment gateway plugin ID
			$this->icon = ''; // URL of the icon that will be displayed on checkout page near your gateway name
			$this->has_fields = true; // in case you need a custom credit card form
			$this->method_title = 'HblPay Gateway';
			$this->method_description = 'Description of HBL payment gateway'; // will be displayed on the options page

			// gateways can support subscriptions, refunds, saved payment methods,
			// but in this tutorial we begin with simple payments
			$this->supports = array(
				'products'
			);

			// Method with all the options fields
			$this->init_form_fields();

			// Load the settings.
			$this->init_settings();
			$this->title = $this->get_option( 'title' );
			$this->description = $this->get_option( 'description' );
			$this->enabled = $this->get_option( 'enabled' );
			$this->private_key = $this->get_option( 'private_key' );
			$this->publishable_key = $this->get_option( 'gateway_public_key' );
			// $this->testmode = 'yes' === $this->get_option( 'testmode' );
			// $this->private_key = $this->testmode ? $this->get_option( 'test_private_key' ) : $this->get_option( 'private_key' );
			// $this->publishable_key = $this->testmode ? $this->get_option( 'test_publishable_key' ) : $this->get_option( 'gateway_public_key' );

			// This action hook saves the settings
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );

			// We need custom JavaScript to obtain a token
			add_action( 'wp_enqueue_scripts', array( $this, 'payment_scripts' ) );


			// You can also register a webhook here
			 add_action( 'rest_api_init', 'mark_status_completed');
 		}

		/**
 		 * Plugin options, we deal with it in Step 3 too
 		 */
		public function init_form_fields()
		{
				$this->form_fields = array(
				'enabled' => array(
					'title'       => 'Enable/Disable',
					'label'       => 'Enable HBLPay Gateway',
					'type'        => 'checkbox',
					'description' => '',
					'default'     => 'no'
				),
				'is_live' => array(
					'title'       => 'Live Environment',
					'label'       => 'Enable Live Environment',
					'type'        => 'checkbox',
					'description' => '',
					'default'     => 'no'
				),
				'use_proxy' => array(
					'title'       => 'Use Proxy',
					'label'       => 'Enable Proxy',
					'type'        => 'checkbox',
					'description' => '',
					'default'     => 'no'
				),
				'proxy' => array(
					'title'       => 'Proxy',
					'type'        => 'text'
				),
				'title' => array(
					'title'       => 'Title',
					'type'        => 'text',
					'description' => 'This controls the title which the user sees during checkout.',
					'default'     => 'HBL Pay',
					'desc_tip'    => true,
				),
				'description' => array(
					'title'       => 'Description',
					'type'        => 'textarea',
					'description' => 'This controls the description which the user sees during checkout.',
					'default'     => 'Pay through HBL payment gateway.',
				),
				'client_name' => array(
					'title'       => 'Client Name',
					'type'        => 'text'
				),
				'channel' => array(
					'title'       => 'Channel',
					'type'        => 'text'
				),
				'password' => array(
					'title'       => 'Password',
					'type'        => 'password'
				),
				// 'return_url' => array(
					// 'title'       => 'URL',
					// 'type'        => 'text'
				// ),

				'gateway_public_key' => array(
					'title'       => 'Gateway Public Key',
					'type'        => 'text'
				),

				'private_key' => array(
					'title'       => 'Store Private Key',
					'type'        => 'password'
				),
				'selected_method' => array(
					'title'       => 'Selected Payment Gateway',
					'type'        => 'select',
					'options'       => array(
						'0'          => __("None", "woocommerce"),
						'1001'  => __("Union Pay", "woocommerce"),
						'1002'  => __("Cybersource", "woocommerce"),
						)
				)
			);
		}

		public function payment_scripts()
		{

		}

		/*
 		 * Fields validation, more in Step 5
		 */
		public function validate_fields()
		{
			if( empty( $_POST[ 'billing_first_name' ]) ) {
			wc_add_notice(  'First name is required!', 'error' );
			return false;
			}

			if( empty( $_POST[ 'billing_last_name' ]) ) {
			wc_add_notice(  'Last name is required!', 'error' );
			return false;
			}

			if( empty( $_POST[ 'billing_country' ]) ) {
			wc_add_notice(  'Billing Country is required!', 'error' );
			return false;
			}

			if( empty( $_POST[ 'billing_address_1' ]) ) {
			wc_add_notice(  'Billing Address Line 1 is required!', 'error' );
			return false;
			}

			if( empty( $_POST[ 'billing_city' ]) ) {
			wc_add_notice(  'Billing City is required!', 'error' );
			return false;
			}

			// if( empty( $_POST[ 'billing_state' ]) ) {
			// wc_add_notice(  'Billing State is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'billing_postcode' ]) ) {
			// wc_add_notice(  'Billing Postal Code is required!', 'error' );
			// return false;
			// }

			if( empty( $_POST[ 'billing_phone' ]) ) {
			wc_add_notice(  'Billing Phone is required!', 'error' );
			return false;
			}

			if( empty( $_POST[ 'billing_email' ]) ) {
			wc_add_notice(  'Billing Email is required!', 'error' );
			return false;
			}

			// if( empty( $_POST[ 'shipping_first_name' ]) ) {
			// wc_add_notice(  'Shipping First Name is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_last_name' ]) ) {
			// wc_add_notice(  'Shipping Last Name is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_country' ]) ) {
			// wc_add_notice(  'Shipping Country is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_address_1' ]) ) {
			// wc_add_notice(  'Shipping Address Line 1 is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_city' ]) ) {
			// wc_add_notice(  'Shipping City is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_state' ]) ) {
			// wc_add_notice(  'Shipping State is required!', 'error' );
			// return false;
			// }

			// if( empty( $_POST[ 'shipping_postcode' ]) ) {
			// wc_add_notice(  'Shipping Postal Code is required!', 'error' );
			// return false;
			// }

			return true;
		}

		public function process_payment($order_id)
		{
			error_log('::::::::::::::::process_payment STARTED::::::::::::::::::');
			global $woocommerce;
			$order = wc_get_order($order_id);

			$requestData = $this->getRequestObject($order, $order_id);
			$jsondata = json_encode($requestData);

			$order->update_status('pending');
			//$woocommerce->cart->empty_cart();

			$api_url = '';
			$page_url = '';
			$admin_settings = WC()->payment_gateways->payment_gateways()['hblpay']->settings;

			if($admin_settings['is_live'] === 'yes')
			{
				$api_url = 'https://digitalbankingportal.hbl.com/HostedCheckout/api/checkout';
				$page_url = 'https://digitalbankingportal.hbl.com/HostedCheckout/Site/index.html#/checkout?data=';
			}
			else
			{
				$api_url = 'https://testpaymentapi.hbl.com/HBLPay/api/checkout';
				$page_url = 'https://testpaymentapi.hbl.com/HBLPay/Site/index.html#/checkout?data=';
				// $api_url = 'http://localhost:63896/api/Checkout';
				// $page_url = 'http://localhost:1113/index.html#/checkout?data=';
			}

			 $f_response = callAPI('POST', $api_url, $jsondata);
			 $jsonData = json_decode($f_response,true);
			 $f_url = $page_url . encodeString($jsonData['Data']['SESSION_ID']);

			if(!isset($jsonData['Data']['SESSION_ID']))
			{
				return false;
			}

			error_log('::::::::::::::::process_payment ENDED WITH SUCCESS URL'. $f_url .'::::::::::::::::::');
			return array(
				'result'   => 'success',
				'redirect' => $f_url
			);
		}

		public function getRequestObject($order, $order_id)
		{
			error_log('::::::::::::::::getRequestObject STARTED::::::::::::::::::');
			global $post;

			$shippingPackageName = '';
			$shippingPackageCost = '0';
			foreach( $order->get_items( 'shipping' ) as $item_id => $shipping_item_obj )
			{
			  $shippingPackageName = $shipping_item_obj->get_name();
			  $shippingPackageCost = strval($shipping_item_obj->get_total());
			}

			$shippingName = 'none';
			$ddays = 0;
			$shippingcost = $shippingPackageCost;
			if(strlen($shippingPackageName) > 0)
			{
				$shippingName = $shippingPackageName;
			}
			else
			{
				$shippingName = 'none';
			}

			$orderTotalDiscount = 0;
			foreach ($order->get_items() as $item_id => $item)
			{
				$orderTotalDiscount += (string)((int)$saving_price * (int)$product_quantity);
			}

			$DISCOUNT_ON_TOTAL = $orderTotalDiscount;
			$SUBTOTAL = $order->get_total();

			$bill_to_forename = $order->get_billing_first_name();
			$BillToSurName = $order->get_billing_last_name();
			$bill_to_email = $order->get_billing_email();
			$BillToPhone = $order->get_billing_phone();
			$bill_to_address_line1 = $order->get_billing_address_1();
			if($order->get_billing_address_2() != '')
			{
				$bill_to_address_line1 .= $bill_to_address_line1.' '.$order->get_billing_address_2();
			}

			$BillToCity = $order->get_billing_city();
			error_log('$BillToCity::::::' . $order->get_billing_city() . '::::::$BillToCity');
			$bill_to_address_state = $order->get_billing_state();
			$BillToCountry = $order->get_billing_country();
			if(isset($_POST[ 'billing_postcode' ])){
				$bill_to_address_postal_code = $_POST[ 'billing_postcode' ];
			}
			else {
				$bill_to_address_postal_code = '111';
			}

			$ShipToForeName = $order->get_shipping_first_name();
			$ShipToSurName = $order->get_shipping_last_name();
			$ShipToEmail = $order->get_billing_email();
			$ShipToPhone = $order->get_billing_phone();
			$ShipToAddressLine1 = $order->get_shipping_address_1();

			if($order->get_shipping_address_2() != '')
			{
				$ShipToAddressLine1 .= $ShipToAddressLine1.' '.$order->get_shipping_address_2();
			}

			$ShipToCity = $order->get_shipping_city();
			$ShipToState = $order->get_shipping_state();
			$ShipToCountry = $order->get_shipping_country();
			$ShipToPostalCode = $order->get_shipping_postcode();

			$admin_settings = WC()->payment_gateways->payment_gateways()['hblpay']->settings;

			$USER_ID = $admin_settings['client_name'];
			$PASSWORD = $admin_settings['password'];
			$CHANNEL = $admin_settings['channel'];
			$RETURN_URL = home_url() . '/wp-json/hblpay_response/v1/checkout';
			$CANCEL_URL = home_url() . '/wp-json/hblpay_response/v1/checkout';
			//$RETURN_URL = $admin_settings['return_url'] . '/wp-json/hblpay_response/v1/checkout';
			//$CANCEL_URL = $admin_settings['return_url'] . '/wp-json/hblpay_response/v1/checkout';
			$Default_Payment_Gateway = $admin_settings['selected_method'];



			/////////-------Section MDD3 and MDD4 Start-------/////////
			global $woocommerce;
			$cart_items = $woocommerce->cart->get_cart();
			$cb_items = array();

			 if(!empty($cart_items))
			 {
				 if(count($cart_items) == 1)
				 {
					 $x = 0;
					 foreach($cart_items  as $values)
					 {
						 if($values[ 'product_id' ])
						 {
							 $product = new WC_Product( $values['product_id']);
							 $products_cats = $product->get_category_ids();
						 }
						 else
						 {
							 $product = new WC_Product( $values['variation_id']);
							 $products_cats = $product->get_category_ids();
						 }

						 $_product = $values['data']->post;

						 $cb_items[ 'merchant_defined_data4' ] = cyber_clean($_product->post_title);

						if( is_array($products_cats) && ! empty($products_cats))
						{
							$c = array();
							foreach ($products_cats as $value)
							{
								if( $term = get_term_by( 'id', $value, 'product_cat' ) )
								{
									$c[] = $term->name;
								}
							}

							$products_cats = implode( ',', $c );
						}
						else
						{
							$products_cats = '';
						}

						$cb_items['merchant_defined_data3'] = cyber_clean($products_cats);

						 $x++;
					 }
				 }
				 else
				 {
					$x = 0;
					foreach( $cart_items  as $values )
					{

						if( $values[ 'product_id' ] )
						{
							$product = new WC_Product( $values['product_id']);
							$products_cats = $product->get_category_ids();
						}
						else
						{
							$product = new WC_Product( $values['variation_id']);
							$products_cats = $product->get_category_ids();
						}

						$_product = $values['data']->post;

						$mdd_product['name'][] = $_product->post_title;

						if( ! empty($products_cats) && is_array($products_cats))
						{
							foreach ( $products_cats as $key => $value)
							{
								$mdd_product[ 'cats' ][]  = $value;
							}
						}
						else
						{
							$mdd_product[ 'cats' ]  = $products_cats;
						}

						$x++;
					}

					if(!empty($mdd_product[ 'name' ]) && is_array($mdd_product[ 'name' ]))
					{
						$cb_items['merchant_defined_data4'] = cyber_clean(implode( ',', $mdd_product[ 'name' ]));
					}

					if( ! empty($mdd_product[ 'cats' ]) && is_array($mdd_product[ 'cats' ] ))
					{
						$c = array();

						foreach ($mdd_product[ 'cats' ] as  $value)
						{
							if( $term = get_term_by( 'id', $value, 'product_cat' ) )
							{
								$c[] = $term->name;
							}
						}
						$cb_items[ 'merchant_defined_data3' ] = cyber_clean(implode( ',', $c));
					}

				 }
			 }

			/////////-------Section MDD3 and MDD4 END-------/////////
			$consumer_id = get_current_user_id();
			$previous_customer = ( $consumer_id == 0 ? 'NO' : 'YES' );

			$mdd1 = 'WC';
			$mdd2 = 'YES';
			$mdd3 = $cb_items[ 'merchant_defined_data3' ];
			$mdd4 = $cb_items[ 'merchant_defined_data4' ];
			$mdd5 = '';
			if($previous_customer)
			{
				$mdd5 = $consumer_id;
			}

			$mdd6 = $shippingPackageName;
			$mdd7 = $woocommerce->cart->get_cart_contents_count();
			$mdd8 = $woocommerce->customer->get_billing_country();

			//---------------MERCHANT MANUAL CONFIGURATION SECTION (start)---------------//
			// $mdd9 = $admin_settings['merchant_data_9'];
			// $mdd10 = $admin_settings['merchant_data_10'];
			// $mdd11 = $admin_settings['merchant_data_11'];
			// $mdd12 = $admin_settings['merchant_data_12'];
			// $mdd13 = $admin_settings['merchant_data_13'];
			// $mdd14 = $admin_settings['merchant_data_14'];
			// $mdd15 = $admin_settings['merchant_data_15'];
			// $mdd16 = $admin_settings['merchant_data_16'];
			// $mdd17 = $admin_settings['merchant_data_17'];
			// $mdd18 = $admin_settings['merchant_data_18'];
			// $mdd19 = $admin_settings['merchant_data_19'];
			//---------------MERCHANT MANUAL CONFIGURATION SECTION (end)---------------//

			$mdd20 = __('NO', 'woocommerce');

			$mddallowedlength = 100;

			$currency_code = $order->get_currency();

			$customer_id = $order->get_user_id();
			$enc_key = $admin_settings['gateway_public_key'];
			$enc_key = str_replace("-----BEGIN PUBLIC KEY-----","-----BEGIN PUBLIC KEY-----\n",$enc_key);
			$enc_key = str_replace("-----END PUBLIC KEY-----","\n-----END PUBLIC KEY-----",$enc_key);

// Default to customer billing address--------check is enabled
			if($ShipToForeName == '' && $ShipToSurName == '' &&  $ShipToAddressLine1 == '' && $ShipToCity == '' && $ShipToState == '' && $ShipToCountry == '' && $ShipToPostalCode == '' ) {

			$custom_data = array (
				 'USER_ID' => $USER_ID,
				 'PASSWORD' => encryptData($PASSWORD,$enc_key),
				'CHANNEL' => encryptData($CHANNEL,$enc_key),
				'RETURN_URL' => encryptData($RETURN_URL,$enc_key),
				'CANCEL_URL' => encryptData($CANCEL_URL,$enc_key),
				'TYPE_ID' => encryptData($Default_Payment_Gateway,$enc_key),
				'SHIPPING_DETAIL' => array (
					'NAME' => encryptData($shippingName,$enc_key),
					'DELIEVERY_DAYS' => encryptData($ddays,$enc_key),//modify if shipping days applicable
					'SHIPPING_COST' => encryptData($shippingcost,$enc_key)
				),
				'ORDER' => array (
					'DISCOUNT_ON_TOTAL' => encryptData($DISCOUNT_ON_TOTAL,$enc_key),
					'SUBTOTAL' => encryptData($SUBTOTAL,$enc_key)
				),
				'ADDITIONAL_DATA' => array (
					'BILL_TO_FORENAME' => encryptData($bill_to_forename,$enc_key),
					'BILL_TO_SURNAME' => encryptData($BillToSurName,$enc_key),
					'BILL_TO_EMAIL' => encryptData($bill_to_email,$enc_key),
					'BILL_TO_PHONE' => encryptData($BillToPhone,$enc_key),
					'BILL_TO_ADDRESS_LINE' => encryptData(TrimString(clean_special_chars($bill_to_address_line1),50),$enc_key),
					'BILL_TO_ADDRESS_CITY' => encryptData(TrimString(clean_special_chars($BillToCity),50),$enc_key),
					'BILL_TO_ADDRESS_STATE' => encryptData($bill_to_address_state,$enc_key),
					'BILL_TO_ADDRESS_COUNTRY' => encryptData($BillToCountry,$enc_key),
					'BILL_TO_ADDRESS_POSTAL_CODE' => encryptData($bill_to_address_postal_code,$enc_key),

					'CURRENCY' => encryptData($currency_code,$enc_key),
					'REFERENCE_NUMBER' => encryptData($order_id,$enc_key),
					'PAYMENT_TOKEN'=> $token_valid,
					'PAYMENT_TYPE'=> encryptData($payment_type,$enc_key),
					'CUSTOMER_ID' => encryptData($customer_id,$enc_key),
					'MerchantFields' => array (
						'MDD1' => encryptData(TrimString($mdd1,$mddallowedlength),$enc_key),
						'MDD2' => encryptData(TrimString($mdd2,$mddallowedlength),$enc_key),
						'MDD3' => encryptData(TrimString($mdd3,$mddallowedlength),$enc_key),
						'MDD4' => encryptData(TrimString($mdd4,$mddallowedlength),$enc_key),
						'MDD5' => encryptData(TrimString($mdd5,$mddallowedlength),$enc_key),
						'MDD6' => encryptData(TrimString($mdd6,$mddallowedlength),$enc_key),
						'MDD7' => encryptData(TrimString($mdd7,$mddallowedlength),$enc_key),
						'MDD8' => encryptData(TrimString($mdd8,$mddallowedlength),$enc_key),
						'MDD20' => encryptData(TrimString($mdd20,$mddallowedlength),$enc_key)
					)
				)
			 );
 }
 else{

	$custom_data = array (
				 'USER_ID' => $USER_ID,
				 'PASSWORD' => encryptData($PASSWORD,$enc_key),
				'CHANNEL' => encryptData($CHANNEL,$enc_key),
				'RETURN_URL' => encryptData($RETURN_URL,$enc_key),
				'CANCEL_URL' => encryptData($CANCEL_URL,$enc_key),
				'TYPE_ID' => encryptData($Default_Payment_Gateway,$enc_key),
				'SHIPPING_DETAIL' => array (
					'NAME' => encryptData($shippingName,$enc_key),
					'DELIEVERY_DAYS' => encryptData($ddays,$enc_key),//modify if shipping days applicable
					'SHIPPING_COST' => encryptData($shippingcost,$enc_key)
				),
				'ORDER' => array (
					'DISCOUNT_ON_TOTAL' => encryptData($DISCOUNT_ON_TOTAL,$enc_key),
					'SUBTOTAL' => encryptData($SUBTOTAL,$enc_key)
				),
				'ADDITIONAL_DATA' => array (
					'BILL_TO_FORENAME' => encryptData($bill_to_forename,$enc_key),
					'BILL_TO_SURNAME' => encryptData($BillToSurName,$enc_key),
					'BILL_TO_EMAIL' => encryptData($bill_to_email,$enc_key),
					'BILL_TO_PHONE' => encryptData($BillToPhone,$enc_key),
					'BILL_TO_ADDRESS_LINE' => encryptData(TrimString(clean_special_chars($bill_to_address_line1),50),$enc_key),
					'BILL_TO_ADDRESS_CITY' => encryptData(TrimString(clean_special_chars($BillToCity),50),$enc_key),
					'BILL_TO_ADDRESS_STATE' => encryptData($bill_to_address_state,$enc_key),
					'BILL_TO_ADDRESS_COUNTRY' => encryptData($BillToCountry,$enc_key),
					'BILL_TO_ADDRESS_POSTAL_CODE' => encryptData($bill_to_address_postal_code,$enc_key),

					'SHIP_TO_FORENAME' => encryptData($ShipToForeName,$enc_key),
					'SHIP_TO_SURNAME' => encryptData($ShipToSurName,$enc_key),
					'SHIP_TO_PHONE' => encryptData($ShipToPhone,$enc_key),
					'SHIP_TO_ADDRESS_LINE' => encryptData(TrimString(clean_special_chars($ShipToAddressLine1),50),$enc_key),
					'SHIP_TO_ADDRESS_CITY' => encryptData(TrimString(clean_special_chars($ShipToCity),29),$enc_key),
					'SHIP_TO_ADDRESS_STATE' => encryptData($ShipToState,$enc_key),
					'SHIP_TO_ADDRESS_COUNTRY' => encryptData($ShipToCountry,$enc_key),
					'SHIP_TO_ADDRESS_POSTAL_CODE' => encryptData($ShipToPostalCode,$enc_key),

					'CURRENCY' => encryptData($currency_code,$enc_key),
					'REFERENCE_NUMBER' => encryptData($order_id,$enc_key),
					'PAYMENT_TOKEN'=> $token_valid,
					'PAYMENT_TYPE'=> encryptData($payment_type,$enc_key),
					'CUSTOMER_ID' => encryptData($customer_id,$enc_key),
					'MerchantFields' => array (
						'MDD1' => encryptData(TrimString($mdd1,$mddallowedlength),$enc_key),
						'MDD2' => encryptData(TrimString($mdd2,$mddallowedlength),$enc_key),
						'MDD3' => encryptData(TrimString($mdd3,$mddallowedlength),$enc_key),
						'MDD4' => encryptData(TrimString($mdd4,$mddallowedlength),$enc_key),
						'MDD5' => encryptData(TrimString($mdd5,$mddallowedlength),$enc_key),
						'MDD6' => encryptData(TrimString($mdd6,$mddallowedlength),$enc_key),
						'MDD7' => encryptData(TrimString($mdd7,$mddallowedlength),$enc_key),
						'MDD8' => encryptData(TrimString($mdd8,$mddallowedlength),$enc_key),
						// 'MDD9' => encryptData(TrimString($mdd9,$mddallowedlength),$enc_key),
						// 'MDD10' => encryptData(TrimString($mdd10,$mddallowedlength),$enc_key),
						// 'MDD11' => encryptData(TrimString($mdd11,$mddallowedlength),$enc_key),
						// 'MDD12' => encryptData(TrimString($mdd12,$mddallowedlength),$enc_key),
						// 'MDD13' => encryptData(TrimString($mdd13,$mddallowedlength),$enc_key),
						// 'MDD14' => encryptData(TrimString($mdd14,$mddallowedlength),$enc_key),
						// 'MDD15' => encryptData(TrimString($mdd15,$mddallowedlength),$enc_key),
						// 'MDD16' => encryptData(TrimString($mdd16,$mddallowedlength),$enc_key),
						// 'MDD17' => encryptData(TrimString($mdd17,$mddallowedlength),$enc_key),
						// 'MDD18' => encryptData(TrimString($mdd18,$mddallowedlength),$enc_key),
						// 'MDD19' => encryptData(TrimString($mdd19,$mddallowedlength),$enc_key),
						'MDD20' => encryptData(TrimString($mdd20,$mddallowedlength),$enc_key)
					)
				)
			 );

}

			$custom_data['ORDER'] =  array (
					'DISCOUNT_ON_TOTAL' => encryptData($DISCOUNT_ON_TOTAL,$enc_key),
					'SUBTOTAL' => encryptData($SUBTOTAL,$enc_key),
					'OrderSummaryDescription' => array()
				);

			$OrderSummaryDescription = array();

			$parent_category = 'Uncategorized';
			$child_category = 'Uncategorized';

			$orderTotalDiscount = 0;
			foreach ($order->get_items() as $item_id => $item)
			{
				$product = $item->get_product();

				$terms = get_the_terms ( $product->get_id(), 'product_cat' );

				foreach ( $terms as $term )
				{
					if($term->parent == 0)
					{
						$parent_category = $term->name;
					}
					else if($term->parent != 0)
					{
						$child_category = $term->name;
					}

					if(count($terms) == 1)
					{
						$child_category = $parent_category;
					}
				}

				$regular_price = (float) $product->get_regular_price();
				$sale_price = (float) $product->get_price();
				$saving_price = $regular_price - $sale_price;

				$product_quantity = $item->get_quantity();
				$orderTotalDiscount += (string)((int)$saving_price * (int)$product_quantity);

				$product_name = $item->get_name();
				$product_total_price = $item['subtotal'];
				$product_unit_price = (string)((int)$product_total_price / (int)$product_quantity);

				$OrderSummaryDescription[] = [
						'ITEM_NAME' => encryptData(TrimString(RemoveBlackListCharacters($product_name),100),$enc_key),
						'QUANTITY' => encryptData(intval($product_quantity),$enc_key),
						'UNIT_PRICE' => encryptData($product_unit_price,$enc_key),
						'OLD_PRICE' => encryptData($regular_price,$enc_key),
						'CATEGORY' => encryptData(TrimString(RemoveBlackListCharacters($parent_category),100),$enc_key),
						'SUB_CATEGORY' => encryptData(TrimString(RemoveBlackListCharacters($child_category),100),$enc_key),
						];
			}

			$custom_data['ORDER']['OrderSummaryDescription'] = $OrderSummaryDescription;
			error_log('::::::::::::::::getRequestObject ENDED::::::::::::::::::');
			error_log(print_r ($custom_data,1));
			return $custom_data;
		}
 	}

	function callAPI($method, $url, $data)
	{
		try
		{
			error_log('::::::::::::::::callAPI Started::::::::::::::::::');
			error_log(print_r($data));
			$admin_settings = WC()->payment_gateways->payment_gateways()['hblpay']->settings;
		    $curl = curl_init();
			switch ($method)
			{
				case "POST":
					curl_setopt($curl, CURLOPT_POST, 1);
					if ($data)
						curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
					break;
				case "PUT":
					curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "PUT");
					if ($data)
					curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
					break;
				default:
					if ($data)
						$url = sprintf("%s?%s", $url, http_build_query($data));
			}

			curl_setopt($curl, CURLOPT_URL, $url);
			curl_setopt($curl, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
			curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($curl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);


			error_log('URL : '.$url);

			if($admin_settings['is_live'] === 'yes')
			{
				curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 0);
				curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
			}

			if($admin_settings['use_proxy'] === 'yes')
			{
				$proxy = $admin_settings['proxy'];
				curl_setopt($curl, CURLOPT_PROXY, $proxy);
			}

			$result = curl_exec($curl);

			error_log($result);

			if(!$result)
			{
				error_log("Internet Connection Failure");
				return false;
			}
			curl_close($curl);

			 error_log('::::::::::::::::callAPI ENDED::::::::::::::::::');
			return $result;
		}
		catch (Exception $e)
		{
			error_log($e->getMessage());
			die("Something Went wrong With Your Request. Please Try Again Later !");
		}
	}

	function encryptData($plainData, $publicPEMKey)
	{
		$plainData=utf8_encode($plainData);
		$partialEncrypted = '';
		$encryptionOk = openssl_public_encrypt($plainData, $partialEncrypted, $publicPEMKey,OPENSSL_PKCS1_PADDING);
		return base64_encode($partialEncrypted);
	}

	function encodeString($plainData)
	{
		$plainData=utf8_encode($plainData);
		return base64_encode($plainData);
	}

	function decodeString($encodedData)
	{
		$encodedData = base64_decode($encodedData);
		return utf8_decode($encodedData);
	}

	function decryptData($data, $privatePEMKey)
	{
		$DECRYPT_BLOCK_SIZE = 512;
		$decrypted = '';

		$data = str_split(base64_decode($data), $DECRYPT_BLOCK_SIZE);
		foreach($data as $chunk)
		{
			$partial = '';

			$decryptionOK = openssl_private_decrypt($chunk, $partial, $privatePEMKey, OPENSSL_PKCS1_PADDING);

			if($decryptionOK === false)
			{
				$decrypted = '';
				return $decrypted;
			}
			$decrypted .= $partial;
		}

		return utf8_decode($decrypted);
	}

	function cyber_clean($string)
	{
		$string = str_replace(' ', '-', $string); // Replaces all spaces with hyphens.
		$string = preg_replace('/[^A-Za-z0-9\-]/', '', $string); // Removes special chars.
		return preg_replace('/-+/', '-', $string); // Replaces multiple hyphens with single one.
	}

	function clean_special_chars($string)
	{
		$string = preg_replace('/[^A-Za-z0-9\-]/', ' ', $string);
		return preg_replace('/-+/', '-', $string);
	}

	function TrimString($value,$length)
	{
		$value = substr($value, 0, $length);
		return $value;
	}

	function RemoveBlackListCharacters($str)
	{
		$chr = array("/","sleep","wait","insert","update","delete","$","~","`","'","truncate","drop","alter","modify","--");
		$res = str_replace($chr,"",$str);
		return $res;
	}

}
