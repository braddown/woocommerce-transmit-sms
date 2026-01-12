<?php
/**
 * WooCommerce Transmit SMS - Admin AJAX Controller
 *
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Register WordPress AJAX handlers
add_action( 'wp_ajax_wbsms_get_sender_ids', 'wbsms_ajax_get_sender_ids' );
add_action( 'wp_ajax_wbsms_test_sms', 'wbsms_ajax_test_sms' );

/**
 * AJAX handler to fetch sender IDs from Kudosity API.
 *
 * @since 3.0.0
 */
function wbsms_ajax_get_sender_ids() {
    // Verify nonce
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'wbsms_admin_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
    }

    // Verify user capabilities
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( $_POST['api_key'] ) : '';
    $api_secret = isset( $_POST['api_secret'] ) ? sanitize_text_field( $_POST['api_secret'] ) : '';

    if ( empty( $api_key ) || empty( $api_secret ) ) {
        wp_send_json_error( array( 'message' => 'API Key and Secret are required.' ) );
    }

    require_once WB_PLUGIN_DIR . '/APIClient2.php';

    $api = new transmitsmsAPI( $api_key, $api_secret );
    $result = $api->getSenderIds();

    if ( isset( $result->error->code ) && $result->error->code === 'SUCCESS' ) {
        $sender_ids = array();

        if ( isset( $result->result->caller_ids ) && is_object( $result->result->caller_ids ) ) {
            foreach ( $result->result->caller_ids as $type => $ids ) {
                if ( is_array( $ids ) ) {
                    $sender_ids[ $type ] = array_map( 'strval', $ids );
                }
            }
        }

        // Cache the sender IDs for 1 hour
        set_transient( 'wbsms_sender_ids', $sender_ids, HOUR_IN_SECONDS );

        wp_send_json_success( array(
            'sender_ids' => $sender_ids,
            'message'    => 'Sender IDs loaded successfully.'
        ) );
    } else {
        $error_message = isset( $result->error->description ) ? $result->error->description : 'Failed to fetch sender IDs.';
        wp_send_json_error( array( 'message' => $error_message ) );
    }
}

/**
 * AJAX handler to send test SMS.
 *
 * @since 3.0.0
 */
function wbsms_ajax_test_sms() {
    // Verify nonce
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'wbsms_admin_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
    }

    // Verify user capabilities
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( $_POST['api_key'] ) : '';
    $api_secret = isset( $_POST['api_secret'] ) ? sanitize_text_field( $_POST['api_secret'] ) : '';
    $phone = isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : '';
    $message = isset( $_POST['message'] ) ? sanitize_textarea_field( $_POST['message'] ) : '';
    $sender_id = isset( $_POST['sender_id'] ) ? sanitize_text_field( $_POST['sender_id'] ) : '';

    if ( empty( $api_key ) || empty( $api_secret ) || empty( $phone ) || empty( $message ) ) {
        wp_send_json_error( array( 'message' => 'All fields are required.' ) );
    }

    require_once WB_PLUGIN_DIR . '/APIClient2.php';

    $api = new transmitsmsAPI( $api_key, $api_secret );
    $result = $api->sendSms( $message, $phone, $sender_id );

    if ( isset( $result->error->code ) && $result->error->code === 'SUCCESS' ) {
        wp_send_json_success( array( 'message' => 'Test SMS sent successfully!' ) );
    } else {
        $error_message = isset( $result->error->description ) ? $result->error->description : 'Failed to send test SMS.';
        wp_send_json_error( array( 'message' => $error_message ) );
    }
}

// Legacy AJAX handlers (for backwards compatibility)
if(isset($_POST['plugin']) && $_POST['plugin'] == 'WB'){
    if(isset($_POST['getlist']) && $_POST['getlist']== 'Y'){
        require_once WB_PLUGIN_DIR .'/APIClient2.php';
        global $wpOption;
        global $wpOptionCustomerList;
        global $wpOptionProductList; 
        global $customerListName;
        $apikey = trim($_POST['WB_apikey']);
        $secret = trim($_POST['WB_apisecret']);
        $recivernumber = trim($_POST['WB_adminNumber']);
        $selectedId = trim($_POST['selected']);
        $api=new transmitsmsAPI($apikey,$secret);
        $offset=1;
        $limit=100;
        $result=$api->getLists($offset,$limit);
        if($result->error->code=='SUCCESS')
        {
            $selected = '';
            
            $arrResult = array();
            $arrResult['status'] = 1;
            $takeId = '';
            foreach ($result->lists as $list) {
               $takeId = $list->id;
                if($selectedId == (int)$list->id) {
                    $selected = 'selected="selected"';
                 }
            }
            if( !get_option($wpOption)) {
              
                //sync for the first time installation
                 //create list on burst sms on first installtion plugin
                $customFields=array('transmit sms woocommerce','client');
                $resultC=$api->addList($customerListName,$customFields); 
                //save ID of BURST SMS LIST
                if(!empty($resultC->id)){
                    update_option($wpOptionCustomerList, $resultC->id);  
                }
                $cusData = get_users('role=Customer');             
                foreach ($cusData as $user) {
                    $customFields=array('description'=> WB_addtoListDesc .' '.get_bloginfo('wpurl'));
                    if(empty($resultC->id))$resultC->id = 0;
                    $resultL=$api->addToList($resultC->id,  $user->billing_phone, $user->first_name,$user->last_name, $customFields);
                }
                //add option at first time
                $statuses = (array) get_terms( 'shop_order_status', array( 'hide_empty' => 0, 'orderby' => 'id' ) );
                $burstcc = array();
                if(isset($_POST['burstcc']) && is_array($_POST['burstcc'])){
                    foreach($_POST['burstcc'] as $key => $val){
                        $arrBccTemp = explode('|',$val);
                        $burstcc[$arrBccTemp[1]] = $arrBccTemp[0];        
                    }
                }
                 $arrSEtting = array('apikey'=>base64_encode($apikey),'apisecret'=>base64_encode($secret),'reciver_number' =>base64_encode($recivernumber),
                    'receivedCustom'=> @$_POST['WB_receivedCustom'],
                    'enaReceivedCustom' => 1, 
                   'sendToBilling'=>1,
                   'sendToShipping'=>1,'addToCustomerL'=>1,'addToPCategory'=>1);
                 update_option($wpOption, addslashes(serialize($arrSEtting)));
                 //set cookies
                setcookie('woocomerceTransmitSmsApiKey',  base64_encode($apikey), time() + (86400 * 30), "/");
                setcookie('woocomerceTransmitSmsSecret',  base64_encode($apisecret), time() + (86400 * 30), "/");
                setcookie('woocomerceTransmitSmsAdminNumber',  base64_encode($recivernumber), time() + (86400 * 30), "/");
                return true;
            }
        }
        else
        {
            delete_option('WBSmsSettings');
            $arrResult['status'] = 0;
            $arrResult['result'] = $result->error->description;
        }
        
        echo json_encode($arrResult);
        exit();
     
    }
    
    //delete country phone code
    if(isset($_POST['action']) && $_POST['action'] == 'deleteCPC' ){
        $WBSms = unserialize(stripslashes(get_option('WBSmsSettings')));
        $burstSmsCountryCode=$WBSms['country_code'];
        unset($burstSmsCountryCode[(int)$_POST['id']]);
        $WBSms['country_code'] = $burstSmsCountryCode;
        update_option( 'WBSmsSettings', addslashes(serialize($WBSms)));
        exit();
    }
    if(isset($_POST['action']) && $_POST['action'] == 'testSMS' ){
        require_once WB_PLUGIN_DIR . '/APIClient2.php';
        $phone = trim($_POST['phone']);
        $arrPhone = explode(',',$phone);
        $msg = trim($_POST['message']);
        $burstSmsApiKey  = trim($_POST['key']);
        $burstSmsApiSecret  = trim($_POST['secret']);
        $WBmsAPI = new transmitsmsAPI($burstSmsApiKey, $burstSmsApiSecret);
        foreach($arrPhone as $key =>$tPhone){
            $result=$WBmsAPI->sendSms($msg, trim($tPhone)); 
        }
        if($result->error->code=='SUCCESS'){ 
            echo 'success';   
        }else{
           echo $result->error->description;
        } 
        exit();
    }
}
if(isset($_POST['WB_hidden']) && $_POST['WB_hidden'] == "Y"){
	if(WBSMSC_handleSubmit()){
	   echo 'success';
	}else echo 'fail';
    exit();
}



function  WBSMSC_handleSubmit(){
    global $wpOption;
    $apikey = base64_encode(trim($_POST['WB_apikey']));
    $apisecret = base64_encode(trim($_POST['WB_apisecret']));
    $recivernumber = base64_encode(trim($_POST['WB_adminNumber']));
    $ownerCostum = empty($_POST['WB_ownerCostum'])?'':$_POST['WB_ownerCostum'];
    $receivedCustom = trim($_POST['WB_receivedCustom']);
    $listId = $_POST['WB_addToList'];
    $statuses = unserialize($_POST['statuses']);
    $burstcc = array();
    if(isset($_POST['burstcc']) && is_array($_POST['burstcc'])){
        foreach($_POST['burstcc'] as $key => $val){
            $arrBccTemp = explode('|',$val);
            $burstcc[$arrBccTemp[1]] = $arrBccTemp[0];        
        }
    }
    $arrSEtting = array('apikey'=>$apikey,'apisecret'=>$apisecret,'reciver_number' =>$recivernumber,
                    'ownerCostum'=>$ownerCostum,'receivedCustom'=> $receivedCustom,
                    'enaReceivedCustom' => empty($_POST['WB_enaReceivedCustom'])?'':$_POST['WB_enaReceivedCustom'], 
                   'list_id'=>$listId,
                   'sendToBilling' =>empty($_POST['toBilling'])?'':$_POST['toBilling'], 
                   'sendToShipping' =>empty($_POST['toShipping'])?'':$_POST['toShipping'],
                   'addToCustomerL' =>empty($_POST['addToCustomerL'])?'':$_POST['addToCustomerL'],
                   'addToPCategory' =>empty($_POST['addToPCategory'])?'':$_POST['addToPCategory']
                   );
                   
    //add order status
   
    foreach($statuses as $ks => $orderStatus){
        if($orderStatus->slug == 'on-hold')  $orderStatus->slug = 'onhold';
        $arrSEtting[$orderStatus->slug.'Custom'] =   trim($_POST['WB_'.$orderStatus->slug.'Custom']);
        $arrSEtting['ena'.ucfirst($orderStatus->slug).'Custom'] =  empty($_POST['WB_ena'.ucfirst($orderStatus->slug).'Custom'])?'':$_POST['WB_ena'.ucfirst($orderStatus->slug).'Custom'];
        
    }
    update_option($wpOption, base64_encode(serialize($arrSEtting)));
    return true;
   
}



?>
