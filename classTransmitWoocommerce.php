<?php
/**
 * WooCommerce SMS Notifications Class
 *
 * Handles SMS notifications for WooCommerce orders via Kudosity/Transmit SMS API.
 *
 * @since 3.0.0
 */
class WC_BurstSMS {
    public function __construct() {
        add_action('woocommerce_checkout_update_order_meta', array($this, 'custom_checkout_field_update_order_meta'));
        add_action('woocommerce_order_status_changed', array($this, 'sentNotification'));

        if ( ! is_admin() ) {
            add_filter('woocommerce_before_checkout_form', array($this, 'checkedSentNotification'));
            add_filter('woocommerce_checkout_fields', array($this, 'custom_override_checkout_fields'));
            add_action('woocommerce_thankyou', array($this, 'sentNotificationforOrderRecive'));
        }
    }
    public function checkedSentNotification(){
         ob_start();
            ?>
           <script type="text/javascript">
            jQuery(document).ready(function(){
                var avalaibleCountry = ["AU", "US", "NZ", "SG","GB"]; 
                var billing_country = jQuery('#billing_country');
                var inArray = avalaibleCountry.indexOf(billing_country.val());
               
                if(inArray >= 0){
                    jQuery('#sendChangeStatusNotif_field').fadeIn('fast');
                    jQuery('#sendChangeStatusNotif').attr('checked','checked');
                }else {
                    jQuery('#sendChangeStatusNotif').removeAttr('checked');
                    jQuery('#sendChangeStatusNotif_field').fadeOut('fast');
                }
                billing_country.change(function(){
                    var inArray2 = avalaibleCountry.indexOf(billing_country.val());
                    if(inArray2 >= 0){
                        jQuery('#sendChangeStatusNotif_field').fadeIn('fast');
                        jQuery('#sendChangeStatusNotif').attr('checked','checked');
                    }else {
                        jQuery('#sendChangeStatusNotif').removeAttr('checked');
                        jQuery('#sendChangeStatusNotif_field').fadeOut('fast');
                    }
                })
            });
            </script>
         <?PHP
            $jsscript = ob_get_contents();
            ob_end_clean();
            echo $jsscript;
     }
    
     public function sentNotification($order_id){
        global $wpOption;
        $WBSms = unserialize(base64_decode(get_option($wpOption)));
        if(empty($order_id) || (int)$order_id === 0){
            $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
            if(isset($_POST['post_ID'])) {
                 $order_id = absint($_POST['post_ID']);
            }
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        $items = $order->get_items();
        $product_name = '';
        $product_qty = '';
        foreach ($items as $item ) {
            $product_name .= $item->get_name() . ', ';
            $product_qty .= $item->get_quantity() . ', ';
        }
        $product_name = rtrim(trim($product_name), ',');
        $product_qty = rtrim(trim($product_qty), ',');

        $shippingPhoneNumber = $order->get_meta( 'shipping_phone', true );
        $sendChangeStatusNotif = $order->get_meta( 'sendChangeStatusNotif', true );

        // Get order notes
        $order_notes = wc_get_order_notes( array(
            'order_id' => $order_id,
            'limit'    => 1,
            'orderby'  => 'date_created',
            'order'    => 'DESC',
        ) );
        $commentContent = '';
        if ( ! empty( $order_notes ) ) {
            $commentContent = strip_tags( $order_notes[0]->content );
        }

        if((int)$sendChangeStatusNotif == 1 ){
            $order_status = $order->get_status();
            if($order_status == 'on-hold') $order_status = 'onhold';
            $this->sendSMS($order, $order_status.'Custom', false, $product_name, $product_qty, $commentContent);
            if(isset($WBSms['sendToShipping']) && (int)$WBSms['sendToShipping'] > 0){
                if(!empty($shippingPhoneNumber)){
                    // Create override data for shipping recipient
                    $shipping_data = array(
                        'phone' => $shippingPhoneNumber,
                        'first_name' => $order->get_shipping_first_name(),
                        'last_name' => $order->get_shipping_last_name()
                    );
                    $this->sendSMS($order, $order_status.'Custom', false, $product_name, $product_qty, $commentContent, $shipping_data);
                }
            }
        }
    }
  
    public function sendSMS($order, $type, $toAdmin = false, $product_name = null, $product_qty = null, $commentContent = null, $override_data = array()) {
        require_once WB_PLUGIN_DIR . '/APIClient2.php';
        global $wpOption;
        global $arrShortcode;
        $WBSms = unserialize(base64_decode(get_option($wpOption)));
        $burstSmsApiKey  = base64_decode($WBSms['apikey']);
        $burstSmsApiSecret  = base64_decode($WBSms['apisecret']);
        $adminMobile = base64_decode($WBSms['reciver_number']);

        // Get sender ID from settings
        $senderId = '';
        if ( isset($WBSms['sender_id']) && ! empty($WBSms['sender_id']) ) {
            $senderId = base64_decode($WBSms['sender_id']);
        }

        // Use override data if provided (for shipping address SMS)
        $billing_phone = ! empty($override_data['phone']) ? $override_data['phone'] : $order->get_billing_phone();
        $billing_first_name = ! empty($override_data['first_name']) ? $override_data['first_name'] : $order->get_billing_first_name();
        $billing_last_name = ! empty($override_data['last_name']) ? $override_data['last_name'] : $order->get_billing_last_name();

        // Get order date - handle both legacy and HPOS
        $order_date = $order->get_date_created();
        $formatted_date = $order_date ? date_i18n( get_option( 'date_format' ), $order_date->getTimestamp() ) : '';

        $arryReplaceShortcode = array(
            $order->get_id(),
            $formatted_date,
            strip_tags($order->get_formatted_order_total()),
            $order->get_payment_method_title(),
            $billing_first_name,
            $billing_last_name,
            $billing_phone,
            $order->get_billing_email(),
            $order->get_billing_company(),
            $order->get_billing_address_1(),
            $order->get_billing_address_2(),
            $order->get_billing_city(),
            $order->get_billing_state(),
            $order->get_billing_postcode(),
            $order->get_billing_country(),
            $product_name,
            $product_qty,
            $commentContent
        );

        $textMessage = str_replace($arrShortcode, $arryReplaceShortcode, $WBSms[$type]);
        $textMessage = strip_tags($textMessage);
        $textMessage = urldecode($textMessage);
        $textMessage = html_entity_decode($textMessage);
        $textMessage = str_replace('&#36;', '&', $textMessage);

        $WBmsAPI = new transmitsmsAPI($burstSmsApiKey, $burstSmsApiSecret);
        if($toAdmin){
            $tonumber = explode(',', $adminMobile);
        }else{
            $tonumber = $billing_phone;
            // Reformat number
            $formatTonumber = $WBmsAPI->formatNumber($tonumber, $order->get_billing_country());
            if( isset($formatTonumber->error->code) && $formatTonumber->error->code == 'SUCCESS') {
                $tonumber = $formatTonumber->number->international;
            }
        }

        if((int)$WBSms['ena'.ucfirst($type)] == 1 ){
            if($toAdmin){
                foreach($tonumber as $key => $numberTo){
                    sleep(1);
                    $result = $WBmsAPI->sendSms($textMessage, trim($numberTo), $senderId);
                }
            }else{
                $result = $WBmsAPI->sendSms($textMessage, $tonumber, $senderId);
            }
        }
    }
  
    public function addToList($phoneNumber,$firstname, $lastName,$productListCat= array()){
        //get list option
        require_once WB_PLUGIN_DIR . '/APIClient2.php';
        global $wpOptionCustomerList;
        global $wpOptionProductList; 
        global $wpOption;
        global $customerListName;
        $WBSms =unserialize(base64_decode(get_option($wpOption))); 
        $burstSmsApiKey  = base64_decode($WBSms['apikey']);
        $burstSmsApiSecret  = base64_decode($WBSms['apisecret']);
         $apiConn = new transmitsmsAPI($burstSmsApiKey, $burstSmsApiSecret);
        
        $customFields=array('description'=> WB_addtoListDesc .' '.get_bloginfo('wpurl'));
        $customFieldsList=array('transmit sms woocommerce','client');
        //add to customer list
        if((int)$WBSms['addToCustomerL'] > 0){
            if($listID = get_option($wpOptionCustomerList)){
                $result=$apiConn->addToList($listID, $phoneNumber, $firstname,  $lastName, $customFields);
            }else{ 
                //create list
                $resultC=$apiConn->addList($customerListName,$customFieldsList);
                if(!empty($resultC->id)){
                    update_option($wpOptionCustomerList, $resultC->id);  
                    $result=$apiConn->addToList($resultC->id,  $phoneNumber, $firstname,$lastName, $customFields);
                }
            }
        }
        if((int)$WBSms['addToPCategory'] > 0){
            $arrListProduct = array();
            //check if option exist
            if(!get_option($wpOptionProductList)){
                $arrProductCategory = $this->getProductCategory();
                foreach($arrProductCategory as $key => $val){
                    $resultC=$apiConn->addList($val,$customFieldsList);
                    $productSlugName = strtolower(str_replace(' ','_',$val));
                    if(!empty($resultC->id)){
                        $arrListProduct[$productSlugName] = $resultC->id; 
                        $result=$apiConn->addToList($resultC->id,  $phoneNumber, $firstname,$lastName, $customFields);
                    }
                }
                update_option($wpOptionProductList,$arrListProduct);
            }else{
                $arrListProduct = get_option($wpOptionProductList);
                if(sizeof($productListCat) > 0){
                    foreach($productListCat  as $key =>$val){
                        
                        if(isset($arrListProduct[$key])) {
                             $result=$apiConn->addToList($arrListProduct[$key],  $phoneNumber, $firstname,$lastName, $customFields);
                        }else{
                             //create list
                            $resultC=$apiConn->addList(str_replace('_',' ',$key),$customFieldsList);
                            if(!empty($resultC->id)){
                                $arrListProduct[$key] = $resultC->id;
                                $result=$apiConn->addToList($resultC->id,  $phoneNumber, $firstname,$lastName, $customFields);
                            }
                        }    
                    }
                    update_option($wpOptionProductList,$arrListProduct); 
                }
                //check product category
            }
        }
      }
    public function sentNotificationforOrderRecive(){
        require_once WB_PLUGIN_DIR . '/APIClient2.php';
        global $wpOption;
        $WBSms = unserialize(base64_decode(get_option($wpOption)));
        $burstSmsApiKey  = base64_decode($WBSms['apikey']);
        $burstSmsApiSecret  = base64_decode($WBSms['apisecret']);

        $order_id = apply_filters( 'woocommerce_thankyou_order_id', empty( $_GET['order-received'] ) ? 0 : absint( $_GET['order-received'] ) );
        $order_key = apply_filters( 'woocommerce_thankyou_order_key', empty( $_GET['key'] ) ? '' : wc_clean( $_GET['key'] ) );

        // Handle different types of permalink
        if(empty($order_id) || $order_id == 0){
            $arrUri = explode('/', sanitize_text_field($_SERVER['REQUEST_URI']));
            $keyOrderRecive = array_search('order-received', $arrUri);
            if($keyOrderRecive !== false && isset($arrUri[$keyOrderRecive + 1])){
                $order_id = absint($arrUri[$keyOrderRecive + 1]);
            }
        }

        $order = null;
        if ( $order_id > 0 ) {
            $order = wc_get_order( $order_id );
            if ( $order && $order->get_order_key() !== $order_key ) {
                $order = null;
            }
        }

        if ( ! $order ) {
            return;
        }

        $shippingPhoneNumber = $order->get_meta( 'shipping_phone', true );

        // Prevent sending SMS twice using transient instead of session/cookie
        $transient_key = 'wbsms_sent_' . $order_id;
        if ( ! get_transient( $transient_key ) ) {
            // Add to list
            $items = $order->get_items();
            $product_name = '';
            $product_qty = '';
            if( ! empty($items) ){
                foreach ($items as $item ) {
                    $product_name .= $item->get_name() . ', ';
                    $product_qty .= $item->get_quantity() . ', ';
                }
                $product_name = rtrim(trim($product_name), ',');
                $product_qty = rtrim(trim($product_qty), ',');
            }

            // Get order notes
            $order_notes = wc_get_order_notes( array(
                'order_id' => $order_id,
                'limit'    => 1,
                'orderby'  => 'date_created',
                'order'    => 'DESC',
            ) );
            $commentContent = '';
            if ( ! empty( $order_notes ) ) {
                $commentContent = strip_tags( $order_notes[0]->content );
            }

            $this->sendSMS($order, 'receivedCustom', true, $product_name, $product_qty, $commentContent);

            $arrCategory = array();
            foreach ( $items as $item ) {
                $product_id = $item->get_product_id();
                $terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                    foreach( $terms as $cat ){
                        $cat = strtolower( str_replace( ' ', '_', $cat ) );
                        $arrCategory[$cat] = 1;
                    }
                }
            }

            $WBmsAPI = new transmitsmsAPI($burstSmsApiKey, $burstSmsApiSecret);
            // Reformat number
            $billing_phone = $order->get_billing_phone();
            $formatTonumber = $WBmsAPI->formatNumber($billing_phone, $order->get_billing_country());
            if( isset($formatTonumber->error->code) && $formatTonumber->error->code == 'SUCCESS') {
                $billing_phone = $formatTonumber->number->international;
                $this->addToList($billing_phone, $order->get_billing_first_name(), $order->get_billing_last_name(), $arrCategory);
            }

            // Set transient to prevent duplicate sends (expires in 1 hour)
            set_transient( $transient_key, 1, HOUR_IN_SECONDS );
        }

        // Add shipping number to thank you page
        if( ! empty($shippingPhoneNumber) ){
            $escaped_phone = esc_js( $shippingPhoneNumber );
            echo '<script type="text/javascript">
                jQuery(document).ready(function(){
                    jQuery(".customer_details").append("<dt>Shipping Telephone:</dt><dd>' . $escaped_phone . '</dd>");
                });
            </script>';
        }
    }
    public function dispalyMsgOut() {
        global $bsMsgResult;
        ob_start();
        ?>
       <script type="text/javascript">
        jQuery(document).ready(function(){
                    jQuery('.entry-header').prepend('<?=$bsMsgResult ?>');
        });
        </script>
        <?PHP
        $jsscript = ob_get_contents();
        ob_end_clean();
        echo $jsscript;
    
    }
    public function my_enqueue() {
       wp_enqueue_style('wbsms-style', WB_PLUGIN_URL . '/assets/style.css', array(), WB_VERSION);
    }
    public function sentNotificationforNote(){
        echo 'dont come here, i am Ghost';
        exit();
    }
  
    //add phone field on shipping
    public function custom_override_checkout_fields( $fields ) {
         $fields['shipping']['shipping_phone'] = array(
            'label'     => __('Mobile', 'woocommerce'),
            'placeholder'   => _x('Mobile', 'placeholder', 'woocommerce'),
            'required'  => false,
            'class'     => array('form-row-wide'),
            'clear'     => true
         );

         $fields['billing']['sendChangeStatusNotif'] = array(
            'type' => 'checkbox',
            'class'=> array('input-checkbox'),
            'id' =>'sendChangeStatusNotif',
            'checked'=>'checked',
            'label'     => __('Send me status updates by SMS', 'woocommerce'),
            'required'  => false,
          );
         
         $fields['billing']['billing_phone']['label'] = __('Mobile', 'woocommerce');
         $fields['billing']['billing_phone']['placeholder'] = _x('Mobile', 'placeholder', 'woocommerce');
        return $fields;
    }
    public function custom_checkout_field_update_order_meta( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $shipping_phone = isset($_POST['shipping_phone']) ? sanitize_text_field($_POST['shipping_phone']) : '';
        $send_notification = isset($_POST['sendChangeStatusNotif']) ? absint($_POST['sendChangeStatusNotif']) : 0;

        $order->update_meta_data( 'shipping_phone', $shipping_phone );
        $order->update_meta_data( 'sendChangeStatusNotif', $send_notification );
        $order->save();
    }
    public function getProductCategory(){
        $args = array(
            'taxonomy'   => 'product_cat',
            'orderby'    => 'name',
            'hide_empty' => false,
            'parent'     => 0, // Only top-level categories
        );

        $categories = get_terms( $args );
        $productcategory = array();

        if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) {
            foreach ( $categories as $cat ) {
                $productcategory[] = $cat->name;
            }
        }

        return $productcategory;
    }
}