<?php

$cgiuid = "";
$section = 'invite';
$sections = array('invite','current','transfers');

$guest_options_to_force_to_top_array = Config::get('guest_options_to_force_to_top_array');


if(array_key_exists('as', $_REQUEST))
    $section = $_REQUEST['as'];
if(!strlen($section)) {
    $section = 'invite';
}
if(!in_array($section, $sections)) {
    throw new GUIUnknownAdminSectionException($section);
}

$openpgpkey = null;
if( Config::isTrue('openpgp_enabled')) {
    $user = Auth::user();
    $openpgpkey = $user->openpgp_key;
}
$show_openpgp_user_profile_message = false;
if( Config::isTrue('openpgp_enabled')) {
    foreach(Transfer::availableOptions(false) as $name => $cfg) {
        Logger::error("AAA1 name $name ");
        if($name == TransferOptions::OPENPGP_ENCRYPT_PASSPHRASE_TO_EMAIL) {
            if( !$openpgpkey ) {
                $show_openpgp_user_profile_message = true;
            }
        }
    }
}
Logger::error("AAA show " . $show_openpgp_user_profile_message);

// allow a part of the page to handle a guest option
// and avoid it being handled a second time by other code
$guest_options_handled = array();

$new_guests_can_only_send_to_creator = false;


Guest::forcedOptions();
foreach (Guest::allOptions() as $name => $dfn) {
    Logger::error("AAA2 name $name ");
    if( $name == 'can_only_send_to_me' ) {
        $new_guests_can_only_send_to_creator_default = $dfn['default'];
        if (in_array('available', $dfn) && !$dfn['available']) {
            if (in_array('default', $dfn)) {
                $new_guests_can_only_send_to_creator = $dfn['default'];
            }
        }
    }
}


// Expiry days selection logic
// If selectable_guest_days_valid is empty (default), generate progressive options
// If admin has configured specific values, use those instead
$configuredDays = Config::get('selectable_guest_days_valid');
$maxDays = Config::get('max_guest_days_valid');
$minDays = Config::get('min_guest_days_valid');

if (empty($configuredDays)) {
    // Dynamic expiry days generation based on max_guest_days_valid
    // This provides granular options for short invitations and reasonable intervals for longer ones
    $possibleExpireDays = array();
    
    // Days 1-7: show all individually for fine-grained control
    for ($d = 1; $d <= min(7, $maxDays); $d++) {
        if ($d >= $minDays) {
            $possibleExpireDays[] = $d;
        }
    }
    // Days 8-30: show weekly intervals (14, 21, 28)
    for ($d = 14; $d <= min(30, $maxDays); $d += 7) {
        if ($d >= $minDays) {
            $possibleExpireDays[] = $d;
        }
    }
    // Days 31+: show monthly intervals (30, 60, 90, 120...)
    for ($d = 30; $d <= $maxDays; $d += 30) {
        if ($d >= $minDays) {
            $possibleExpireDays[] = $d;
        }
    }
    // Always include the max value if not already present
    if (!in_array($maxDays, $possibleExpireDays) && $maxDays >= $minDays) {
        $possibleExpireDays[] = $maxDays;
    }
} else {
    // Use admin-configured list
    $possibleExpireDays = $configuredDays;
}

// Include the default value and clean up
array_push($possibleExpireDays, Config::get('default_guest_days_valid'));
asort($possibleExpireDays);
$possibleExpireDays = array_unique($possibleExpireDays, SORT_NUMERIC);
$expireDays = array_filter($possibleExpireDays, function($k) {
    return $k <= Config::get('max_guest_days_valid')
        && $k >= Config::get('min_guest_days_valid');
});

$expireDaysSelected = Config::get('default_guest_days_valid');
if (!in_array($expireDaysSelected, $expireDays)) {
    // If default is filtered out, use the last available option
    $v = array_slice($expireDays, -1);
    $expireDaysSelected = $v[0];
}

$show_get_a_link_or_email_choice_section_header = false;
$show_get_a_link_or_email_choice = false;
$show_email_choice = true;
$get_a_link_hidden_stanza = ' hidden="true" ';
$email_hidden_stanza = ' hidden="true" ';

if(Config::isTrue('guest_can_be_made_to_link')) {

    $show_get_a_link_or_email_choice_section_header = true;
    $show_get_a_link_or_email_choice = true;
    $show_email_choice = true;
    $email_hidden_stanza = "";
    $get_a_link_hidden_stanza = "";
    if(!$show_email_choice) {
        $get_a_link_hidden_stanza = ' hidden="true" ';
    }
}

//
// Note that this needs to be called inside a div with guest_options or transfer_options
//
$displayoption = function($name, $cfg, $transfer = false)
use ( $new_guests_can_only_send_to_creator,
      $new_guests_can_only_send_to_creator_default,
      $openpgpkey )      
{
    // don't show the option for get_a_link if they can't use it.
    if($name == 'get_a_link' && $new_guests_can_only_send_to_creator ) {
        return;
    }
    // don't allow guests to get a link to their upload
    if($name == 'get_a_link' ) {
        return;
    }

    //
    // If the user does not have a pgp public key then we shouldn't offer
    // for them to force the guest to use PGP encryption
    //
    if($name == TransferOptions::OPENPGP_ENCRYPT_PASSPHRASE_TO_EMAIL && !$openpgpkey ) {
        return;
    }    

    // don't allow guests to choose the transfer forward to another server
    if( in_array($name, array(TransferOptions::FORWARD_TO_ANOTHER_SERVER,
                              TransferOptions::FORWARD_SERVER_NAME))) {
        return;
    }

    $default = $cfg['default'];
    if(Auth::isSP()) {
        if($transfer) {
            $default = Auth::user()->defaultTransferOptionState($name);
        } else {
            $default = Auth::user()->defaultGuestOptionState($name);
        }
    }
    if( $name == 'get_a_link' && $new_guests_can_only_send_to_creator_default ) {
        $default = false;
    }
    $checked = $default ? 'checked="checked"' : '';
    $extraDivAttrs = '';
    $hidden = '';
    if($transfer && in_array($name, array(TransferOptions::REDIRECT_URL_ON_COMPLETE))) {
        echo '<div class="fs-switch" data-option="'.$name.'" '. $extraDivAttrs .'>';
        echo '<input id="'.$name.'" name="'.$name.'" type="checkbox">';
        echo '<label for="'.$name.'">'.Lang::tr($name).'</label>';
        echo '</div>';
    } else {
        $lockClassLabel = '';
        $lockClass = '';
        if($name == 'get_a_link' || $name == 'can_only_send_to_me'  || $name == 'openpgp_encrypt_passphrase_to_email') {
            $lockClass = 'get_a_link_lock';
        }

        echo '<div class="fs-switch '.$lockClass.'" '. $extraDivAttrs .'>';
        echo '<input id="'.$name.'" name="'.$name.'" type="checkbox" '.$checked.' />';
        echo '<label for="'.$name.'" class="form-check-label '.$lockClassLabel.'">'.Lang::tr($name).'</label>';
        echo '</div>';
    }
};


?>

<div class="fs-new-invitation">
    <div class="container">
        <div class="row">
            <div class="col">
                <div class="fs-new-invitation__header">
                    <a id='fs-back-link' class="fs-link fs-link--circle" role="button" tabindex="0" aria-label="{tr:back}">
                        <i class='fa fa-angle-left'></i>
                    </a>
                    <h1>{tr:new_invitation}</h1>
                </div>
            </div>
        </div>

        <div class="fs-new-invitation__form">
            <div class="row">
                <div class="col-12 col-sm-12 col-md-8 offset-md-2 col-lg-8 offset-lg-2">
                    <div class="fs-new-invitation__data">
                        <h2>
                            <?php if($show_get_a_link_or_email_choice_section_header) { ?>
                                {tr:choose_guest_invite}
                            <?php } else { ?>
                                {tr:invitation_title}
                            <?php } ?>
                        </h2>
                        <form id="form" action="">
                            <div class="row">
                                <div id="send_voucher" class="col-12">


                                        <?php if($show_get_a_link_or_email_choice) { ?>

                                            <div class="fs-radio-group"
                                                 <?php echo "$get_a_link_hidden_stanza" ?>
                                            >
                                                <input type="radio" id="get_a_link" name="transfer-type" value="transfer-link" class="get_a_link_top_selector get_a_link transfer-link">

                                                <label for="get_a_link" class="fs-radio">
                                                    <div class="fs-radio__option">
                                                        <span class="fs-radio__circle"></span>
                                                        <span class="fs-radio__text">
                                                            {tr:a_new_guest_link}
                                                         </span>
                                                    </div>
                                                    <span class="fs-radio__info">
                                                        {tr:a_new_guest_link_tip}
                                                    </span>
                                                </label>
                                            </div>
                                        <?php } ?>

                                        <?php if($show_email_choice) { ?>
                                            <div class="fs-radio-group"
                                                 <?php echo "$email_hidden_stanza" ?>
                                            >
                                            <input type="radio" id="transfer-email" name="transfer-type" value="transfer-email" class="transfer-email">

                                            <label for="transfer-email" class="fs-radio">
                                                <div class="fs-radio__option">
                                                    <span class="fs-radio__circle"></span>
                                                    <span class="fs-radio__text">
                                                        {tr:a_new_guest_email}
                                                    </span>
                                                </div>
                                                <span class="fs-radio__info">
                                                    {tr:a_new_guest_email_tip}
                                                </span>
                                            </label>
                                        </div>
                                        <?php } ?>
                                        

                                        <div class="email-options emailonly" >
                                            <div>
                                                <div class="fs-input-group">
                                                    <label for="to" class="mandatory">
                                                        {tr:send_invitation_to}
                                                    </label>

                                                    <div>
                                                        <input id="to" name="to" type="email"
                                                               class="fs-input"
                                                               multiple title="{tr:email_separator_msg}" value="" placeholder="{tr:enter_to_email}" />
                                                    </div>
                                                </div>

                                                <div class="fs-new-invitation__recipients recipients"></div>
                                            </div>

                                            <div class="fs-input-group">
                                                <label for="subject">
                                                    {tr:subject}
                                                </label>
                                                <input id="subject" name="subject" type="text" placeholder="{tr:subject}">
                                            </div>

                                            <div class="fs-input-group">
                                                <label for="message">
                                                    {tr:message}
                                                </label>
                                                <textarea id="message" name="message" rows="4" placeholder="{tr:optional_message}"></textarea>
                                            </div>

                                            <label class="invalid hidden-at-page-load" id="message_can_not_contain_urls">{tr:message_can_not_contain_urls}</label>
                                        </div>
                                    
                                    <h2>{tr:transfer_settings}</h2>

                                    <div class="guest_options options_box">
                                        <?php
                                        foreach(Guest::availableOptions(true) as $name => $cfg) {
                                            if( $name == 'does_not_expire' ) {
                                                $guest_options_handled[$name] = 1;
                                                $displayoption($name, $cfg, false);
                                            }
                                        }
                                        ?>
                                    </div>
 
                                    <div class="guest_options options_box">
                                    <?php
                                    foreach(Guest::availableOptions() as $name => $cfg) {
                                        if( in_array( $name, $guest_options_to_force_to_top_array )) {
                                            $displayoption($name, $cfg, false);
                                        }
                                    }
                                    ?>
                                    </div>

                                    <div class="fs-select guest-expires-select-by-days">
                                        <label for="expires-select">
                                            {tr:expires_after}
                                        </label>
                                        <select id="expires-select" name="expires-select">
                                                <?php foreach( $expireDays as $k => $v ) { ?>
                                                    <?php 
                                                    $sel = "";
                                                    if( $expireDaysSelected == $v ) {
                                                        $sel = " selected ";
                                                    }
                                                     ?>
                                                    <option value="<?php echo $v ?>" <?php echo $sel ?> ><?php echo $v ?> {tr:days}</option>
                                                <?php } ?>
                                        </select>
                                    </div>

                                    <div class="fs-select guest_options options_box guest-expires-select-by-picker">
                                        <label for="expires" id="datepicker_label" class="mandatory">{tr:expiry_date}:</label>
                        
                                        <input id="expires" name="expires" type="text" autocomplete="off"
                                               title="<?php echo Lang::trWithConfigOverride('dp_date_format_hint')->r(array('max' => Config::get('max_guest_days_valid'))) ?>"
                                               data-epoch="<?php echo Transfer::getDefaultExpire() ?>"
                                        />
                                    </div>

                                    <div class="fs-collapse">
                                        <button type="button" class="fs-button fs-collapse__open" aria-expanded="false">
                                            <i class="fa fa-chevron-down"></i>
                                            <span>{tr:show_advanced_settings}</span>
                                        </button>
                                        <button type="button" class="fs-button fs-collapse__close" aria-expanded="true">
                                            <i class="fa fa-chevron-up"></i>
                                            <span>{tr:hide_advanced_settings}</span>
                                        </button>
                                        <div class="fs-collapse__content">
                                            <div class="fs-collapse__column">
                                                <strong>{tr:guest_email_settings}</strong>

                                                <div class="guest_options">
                                                    <?php foreach(Guest::availableOptions(false) as $name => $cfg) {
                                                        if( !in_array( $name, $guest_options_to_force_to_top_array )) {
                                                            $displayoption($name, $cfg, false);
                                                        }
                                                    } ?>
                                                </div>

                                                <div class="guest_options">
                                                <?php if(count(Guest::availableOptions(true))) {
                                                    foreach(Guest::availableOptions(true) as $name => $cfg) {
                                                        if( !array_key_exists($name, $guest_options_handled)) {
                                                            if( !in_array( $name, $guest_options_to_force_to_top_array )) {
                                                                $displayoption($name, $cfg, false);
                                                            }
                                                        }
                                                    }
                                                } ?>
                                                </div>
                                            </div>
                                            <div class="fs-collapse__column">
                                                <strong>{tr:guest_transfer_settings}</strong>

                                                <div class="transfer_options">
                                                    <?php foreach(Transfer::availableOptions(false) as $name => $cfg) {
                                                        if( !in_array( $name, $guest_options_to_force_to_top_array )) {
                                                            $displayoption($name, $cfg, true);
                                                        }
                                                    } ?>
                                                </div>

                                                <div class="transfer_options">
                                                <?php if(count(Transfer::availableOptions(true))) {
                                                    foreach(Transfer::availableOptions(true) as $name => $cfg) {
                                                        if( !in_array( $name, $guest_options_to_force_to_top_array )) {
                                                            $displayoption($name, $cfg, true);
                                                        }
                                                    }
                                                } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="fs-new-invitation__actions">
                                        <button type="button" class="fs-button send">
                                            <i class="fa fa-paper-plane"></i>
                                            <span>{tr:send_invitation}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="fs-new-invitation__success">
            <div class="row">
                <div class="col-12 col-sm-12 col-md-8 offset-md-2 col-lg-8 offset-lg-2">
                    <div class="fs-new-invitation__success-info">
                        <h2>
                            {tr:invitation_sent}
                        </h2>
                        <p>
                            {tr:invitation_was_sent_to}
                        </p>
                        <br />
                        <div class="fs-new-invitation__recipients-result">
                            <div class="fs-badge-list">
                            </div>
                        </div>
                        <br />
                        <p id="expires-info">
                            {tr:invitation_expires_in} <span id="expires-days">7</span> {tr:days}.
                        </p>
                        <p id="no-expiry-info" style="display:none;">
                            {tr:does_not_expire}.
                        </p>
                        <br />
                        <ul class="fs-list fs-list--inline">
<!--                            <li>-->
<!--                                <a href="" id="detail-link" class="fs-button">-->
<!--                                    <i class="fa fa-envelope-open"></i>-->
<!--                                    <span>{tr:see_invitation_details}</span>-->
<!--                                </a>-->
<!--                            </li>-->
                            <li>
                                <a href="?s=guests" class="fs-button">
                                    <i class="fa fa-envelope"></i>
                                    <span>{tr:go_to_invitations}</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <?php if($show_openpgp_user_profile_message) { // so many div shells to get layout. ?>
            <div class="fs-new-invitation__form">
                <div class="row">
                    <div class="col-12 col-sm-12 col-md-8 offset-md-2 col-lg-8 offset-lg-2">
                        <div class="fs-new-invitation__data">
                            <div><i class="fa fa-info-circle"></i>{tr:openpgp_blurb_guests_page}</div>
                        </div>
                    </div>
                </div>
            </div>
        <?php } ?>
        
    </div>
</div>

<script type="text/javascript" src="{path:js/new_invitation_page.js}"></script>

