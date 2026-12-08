<?php


$canDownload = true;

if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return (string)$needle !== '' && strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

$have_av = !empty(Config::getArray('avprogram_list'));
function outputBool( $v )
{
    if( $v ) echo "1";
    else     echo "0";
}
function passErrToDesc( $p, $err )
{
    if( $p )   return "succeeded";
    if( $err ) return "error";
    return "failed";
}
function presentAVName( $v )
{
    $ret = Lang::tr("av_name_".$v);
    if( str_starts_with($ret,"{")) {
        $t = Lang::tr($v);
        if( $ret != $t ) {
            $ret = $t;
            if( str_starts_with($ret,"{")) {
                $ret = $v;
            }
        }
    }
    return Template::Q($ret);
}

$rid = 0;
if(Utilities::isTrue(Config::get('download_verification_code_enabled'))) {
    if(array_key_exists('token', $_REQUEST)) {
        $token = $_REQUEST['token'];

        if(Utilities::isValidUID($token)) {

            try {
                // Getting recipient from the token
                $recipient = Recipient::fromToken($token); // Throws
                $rid = $recipient->id;
            } catch (RecipientNotFoundException $e) {
            }
        }
    }
}

if(!array_key_exists('token', $_REQUEST))
    throw new TokenIsMissingException();

$token = $_REQUEST['token'];
if(!Utilities::isValidUID($token))
    throw new TokenHasBadFormatException($token);

try {
    $recipient = Recipient::fromToken($token); // Throws
} catch (RecipientNotFoundException $e) {
    throw new TransferPresumedExpiredException();
}
$transfer = $recipient->transfer;

if($transfer->isExpired()) throw new TransferExpiredException($transfer);

if($transfer->status != TransferStatuses::AVAILABLE) throw new TransferNotAvailableException($transfer);

$sortedFiles = $transfer->files;
usort($sortedFiles, function( $a, $b ) { return strnatcmp( $a->name, $b->name ); });

$downloadLinks = array();
$archiveDownloadLink = '#';
$archiveDownloadLinkFileIDs = '';

if(empty($transfer->options['encryption'])) {
    $fileIds = array();
    foreach($transfer->files as $file) {
        $downloadLinks[$file->id] = Utilities::http_build_query(array(
            'token' => $token,
            'files_ids' => $file->id,
        ), 'download.php?' );
        $fileIds[] = $file->id;
    }
    $archiveDownloadLink = Utilities::http_build_query(array(
        'token' => $token,
    ), 'download.php?' );
    $archiveDownloadLinkFileIDs = implode(',', $fileIds);
}

$isEncrypted = isset($transfer->options['encryption']) && $transfer->options['encryption'];
$canDownloadArchive = count($transfer->files) > 1;
$canDownloadAsTar = true;
$canDownloadAsZip = true;
if($isEncrypted) {
    // Streaming to a local decrypted archive requires StreamSaver feature
    $canDownloadArchive = false;
    // no stream to tar file support yet.
    $canDownloadAsTar = false;
    if( Browser::instance()->allowStreamSaver ) {
        $canDownloadArchive = true;
    }
}

if( $transfer->must_be_logged_in_to_download ) {
    $user = Auth::user();
    if( !$user ) {

        $loginToDownload = GUI::getLoginButton(Utilities::http_build_query(array('token' => $token, 's' => 'download')));
        echo '<div class="must_login_message">';
        echo Lang::tr('must_be_logged_in_to_download_first_person');
        echo '<br/>' . $loginToDownload;
        echo '</div>';

        $canDownload = false;
        $canDownloadAsTar = false;
        $canDownloadAsZip = false;
        // close page
        echo "</div>";
        return;
    }
}

$days_to_expire = $transfer->days_to_expire;

$showdownloadlinks = Utilities::isTrue(Config::get('download_show_download_links'));

$sender_email = $transfer->user_email;
if(array_key_exists('hide_sender_email', $transfer->options) && $transfer->options['hide_sender_email']) {
    $sender_email = "";
}
$sender_email_clean = Template::sanitizeOutputEmail($sender_email);

$hasEncryptedMetadata = false;
if($isEncrypted) {
    $hasEncryptedMetadata = isset($transfer->options['encrypted_metadata']) && $transfer->options['encrypted_metadata'];
}

$formatFileSizeForDisplayQ = function( $filesz ) use ($hasEncryptedMetadata)
{
    if( $hasEncryptedMetadata ) {
        return "{tr:encrypted_metadata_file_size_hidden}";
    }
    return Template::Q(Utilities::formatBytes($filesz));
}

?>



<div class="fs-download transfer_details"
     data-transfer-encrypted="<?php                     echo Template::Q(isset($transfer->options['encryption'])?$transfer->options['encryption']:'false'); ?>"
     data-transfer-id="<?php                            echo Template::Q($transfer->id); ?>"
     data-transfer-have-encrypted-metadata="<?php       echo Template::Q($transfer->have_encrypted_metadata); ?>"
     >
    <div class="container">
        <div class="row">
            <div class="col">
                <div class="fs-download__title">
                    <?php if(strlen($sender_email)) { ?>
                        <h1><?= $sender_email_clean ?> {tr:transferred_these_files}</h1>
                    <?php } ?>
                    <p><?php  echo Lang::tr('transfer_expires_in_x_days')->r(array('days_to_expire' => Template::Q($days_to_expire), 'days' => Template::Q($days_to_expire))) ?></p>
                </div>
            </div>
        </div>

        <hr />

        <div class="row">
            <div class="col col-sm-12 col-md-5 col-lg-6">
                <div class="fs-download__details">
                    <h2>{tr:transfer_details}</h2>
                    <div class="fs-info fs-info--aligned">
                        <strong>{tr:transfer_sent_on}:</strong>
                        <span><?php echo Template::Q(Utilities::formatDate($transfer->created,true)) ?></span>
                    </div>
                    <div class="fs-info fs-info--aligned">
                        <strong>{tr:expiration_date}:</strong>
                        <span><?php echo Template::Q(Utilities::formatDate($transfer->expires, true)) ?></span>
                    </div>
                    <?php if(strlen($sender_email)) { ?>
                        <div class="fs-info fs-info--aligned">
                            <strong>{tr:from}:</strong>
                            <span><?= $sender_email_clean ?></span>
                        </div>
                    <?php } ?>
                    <?php if($transfer->subject) { ?>
                        <div class="fs-info fs-info--aligned">
                            <strong>{tr:subject}:</strong>
                            <span><?php echo Template::replaceTainted($transfer->subject) ?></span>
                        </div>
                    <?php } ?>
                    <?php if($transfer->message) { ?>
                        <div class="fs-info fs-info--aligned top-transfer-message">
                            <strong>{tr:message}:</strong>
                            <span><?php
                                  $isOpenPGPmsg = false;
                                  if( Config::isTrue('openpgp_enabled')) {
                                      if( str_starts_with($transfer->message,"-----BEGIN PGP MESSAGE-----")) {
                                          $isOpenPGPmsg = true;
                                      }
                                  }
                                  
                                  if( $isOpenPGPmsg ) {
                                      // hide it from here is it is clutter.
                                  } else {
                                      echo Template::replaceTainted($transfer->message);
                                  }
                                  ?>
                            </span>
                        </div>
                    <?php } ?>
                    <div class="fs-info fs-info--aligned">
                        <strong>{tr:transfer_size}:</strong>
                        <span class="fs-info-transfer-size"><?php echo $formatFileSizeForDisplayQ($transfer->size) ?></span>
                    </div>
                    <div  class="fs-info">
                        <a href="https://docs.filesender.org/filesender/v3.0/user/download/" target="_blank">{tr:more_information_about_downloading_files}</a>
                    </div>
                </div>
            </div>
            <div class="col col-sm-12 col-md-6 col-lg-6">
                <div class="fs-download__files">
                    <h2>{tr:download_files}</h2>
                    <p>{tr:select_files_to_download}</p>

                    <?php if($canDownloadArchive) { ?>
                        <div class="fs-download__check-all select_all">
                            <label class="fs-checkbox">
                                <label for="check-all" class="select_all_text">
                                    {tr:click_to_check_all}
                                </label>
                                <input id="check-all" type="checkbox">
                                <span class="fs-checkbox__mark toggle-select-all"></span>
                            </label>
                        </div>
                    <?php } ?>

                    <div class="fs-transfer__list">
                        <div class="fs-transfer__files" data-count="<?php echo ($canDownloadArchive)?count($sortedFiles):'1' ?>">
                            <table class="fs-table files">
                                <thead class="fs-transfer__files__thead">
                                    <tr>
                                        <th scope="col">Selected</th>
                                        <th scope="col">File information</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach($sortedFiles as $file) { ?>
                                    <tr class="file" data-id="<?php          echo Template::Q($file->id) ?>"
                                        data-encrypted="<?php                echo Template::Q(isset($transfer->options['encryption'])?$transfer->options['encryption']:'false'); ?>"
                                        data-mime="<?php                     echo Template::Q($file->mime_type); ?>"
                                        data-chunk-size="<?php               echo Template::Q($file->chunk_size); ?>"
                                        data-crypted-chunk-size="<?php       echo Template::Q($file->crypted_chunk_size); ?>"                                       
                                        data-name="<?php                     echo Template::Q($file->path); ?>"
                                        data-size="<?php                     echo Template::Q($file->size); ?>"
                                        data-encrypted-size="<?php           echo Template::Q($file->encrypted_size); ?>"
                                        data-key-version="<?php              echo Template::Q($transfer->key_version); ?>"
                                        data-key-salt="<?php                 echo Template::Q($transfer->salt); ?>"
                                        data-password-version="<?php         echo Template::Q($transfer->password_version); ?>"
                                        data-password-encoding="<?php        echo Template::Q($transfer->password_encoding_string); ?>"
                                        data-password-hash-iterations="<?php echo Template::Q($transfer->password_hash_iterations); ?>"
                                        data-client-entropy="<?php           echo Template::Q($transfer->client_entropy); ?>"
                                        data-fileiv="<?php                   echo Template::Q($file->iv); ?>"
                                        data-fileaead="<?php                 echo Template::Q($file->aead); ?>"
                                        data-transferid="<?php               echo Template::Q($transfer->id); ?>"
                                        data-have-encrypted-metadata="<?php       echo Template::Q($transfer->have_encrypted_metadata); ?>"
                                    >
                                        <td class="fs-table__check-action">
                                            <?php if($canDownloadArchive) { ?>
                                                <label class="fs-checkbox select" title="{tr:select_for_archive_download}">
                                                    <input id="check-<?php echo Template::Q($file->id) ?>" type="checkbox">
                                                    <span class="fs-checkbox__mark"></span>
                                                </label>
                                            <?php } ?>

                                        </td>
                                        <td>
                                            <div>
                                                <span class="name"><?php echo Template::Q($file->path) ?></span>
                                                <span class="size"><?php echo $formatFileSizeForDisplayQ($file->size) ?></span>
                                                <?php if(FileChunkDigest::enabledVerify() && $file->have_chunk_digests) { ?>
                                                    <span class="digest" title="<?php echo Template::Q($file->getHashOfHashes()) ?>">
                                                        &nbsp;ChunkedSha256</span>
                                                    <span class="digests" hidden >
                                                        <?php
                                                        $digests = FileChunkDigest::fromFile($file);
                                                        foreach ($digests as $o) {
                                                            $chunkstart = $o->chunkstart;
                                                            $chunkend = $o->chunkend;
                                                            $chunknumber = $o->chunknumber;
                                                            $digest = Template::Q($o->digest);
                                                            ?>
<span class="digest" data-chunknumber="<?= $chunknumber ?>" data-chunkstart="<?= $chunkstart ?>" data-chunkend="<?= $chunkend ?>" ><?= $digest ?></span>
                                                            <?php 
                                                        }
                                                        ?>
                                                    </span>
                                                <?php } ?>
                                                <?php if($file->hash) { ?>
                                                    <span class="digest" title="Digest of the stored file"><?php echo Template::Q(strtoupper($file->hash_algorithm)) ?> <?php echo Template::Q($file->hash) ?></span>
                                                <?php } ?>
                                                <span class="downloadprogress"></span>
                                                <span class="remove stage1">
                                                    <a rel="nofollow" href="<?php echo empty($downloadLinks[$file->id]) ? '#' : Template::Q($downloadLinks[$file->id]) ?>" class="fs-button fs-button--small fs-button--transparent fs-button--info fs-button--no-text download" title="{tr:download_file}">
                                                        <i class="fa fa-download"></i>
                                                    </a>
                                                </span>
                                                <?php if(FileChunkDigest::enabledVerify() && $file->have_chunk_digests) { ?>
                                                <button data-action="verify" type="button" class="verify-button fs-button fs-button--circle fs-button--no-text    verify" title="{tr:verify_file}">
                                                    <i class="fa fa-check" ></i>
                                                </button>
                                                <?php } ?>
                                            </div>
                                        </td>
                                    </tr>

                                <?php } ?>

                                </tbody>
                            </table>

                            <div class="transfer" data-id="<?php echo Template::Q($transfer->id) ?>"></div>
                            <div class="rid" data-id="<?php echo Template::Q($rid) ?>"></div>
                        </div>
                    </div>

                    <div class="fieldcontainer" id="encryption_description_not_supported">
                        {tr:file_encryption_disabled}
                    </div>

                    <div class="fs-download__total-size">
                        <strong>{tr:size_of_selected_files}</strong>
                        <span>486mb</span>
                    </div>

                    <?php if($canDownloadArchive) { ?>
                        <div class="fs-download__actions archive">
                            <button type="button" class="fs-button archive_download_frame archive_download" title="{tr:archive_download}">
                                <i class="fa fa-download"></i>
                                <span>{tr:archive_download}</span>
                            </button>
                            <?php if($canDownloadAsTar) { ?>
                                <button type="button" class="fs-button archive_tar_download_frame archive_tar_download" title="{tr:archive_tar_download}">
                                    <i class="fa fa-download"></i>
                                    <span>{tr:archive_tar_download}</span>
                                </button>

                            <?php } ?>

                            <div class="archive_download_framex hidden">
                                <form id="dlarchivepost" action="<?php echo Template::Q($archiveDownloadLink) ?>" method="post">
                                    <input class="hidden archivefileids" name="files_ids" value="<?php echo Template::Q($archiveDownloadLinkFileIDs); ?>" />
                                    <input id="dlarchivepostformat" class="hidden " name="archive_format" value="zip" />
                                    <button type="submit"
                                            name="your_name" value="your_value"
                                            class="btn-link">DOWNLOAD
                                    </button>
                                </form>
                            </div>
                            <span class="downloadprogress"/>
                        </div>
                    <?php } ?>

                    <?php if($showdownloadlinks) { ?>
                        <div class="fs-download__actions">
                            <button type="button" class="fs-button script-links" title="{tr:script_download_links}">
                              <i class="fa fa-code"></i>
                              <span>{tr:script_download_links}</span>
                            </button>
                        </div>
                    <?php } ?>

                    <div class="fs-download__zip64-info archive_message mac_archive_message">
                        <p>
                            {tr:mac_archive_message}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// If TeraReceiver is not enabled but is allowed then let the user select it.
// By default it is selected if allowed.
if( $isEncrypted
 && Config::isFalse("terareceiver_enabled" )
 && Config::isTrue("terareceiver_allowed" )) {
?>
<div class="fs-download form-check form-switch custom-control custom-switch" data-option="options">
    <div class="container">
        <div class="row">
            <div class="col">
              <input id="terareceiverenabled" class="form-check-input" name="terareceiverenabled" type="checkbox" checked="checked" />
              <label for="terareceiverenabled" class="form-check-label">{tr:use_terareceiver_for_download}</label>
            </div>
        </div>
    </div>
</div>
<?php } ?>

    
    <?php if( Browser::instance()->allowStreamSaver ) { ?>

<div class="fs-download form-check form-switch custom-control custom-switch" data-option="options">
    <div class="container">
        <div class="row">
            <div class="col">
              <input id="streamsaverenabled" class="form-check-input" name="streamsaverenabled" type="checkbox" checked="checked" />
              <label for="streamsaverenabled" class="form-check-label">{tr:use_streamsaver_for_download}</label>
            </div>
        </div>
    </div>
</div>
    <?php } ?>


    <?php if($have_av) { ?>
<div class="fs-download general2 box" data-transfer-size="<?php echo Template::Q($transfer->size) ?>">
    <div class="container">
        <div class="row">
            <div class="col">
                <div class="avdesc">{tr:av_results_description}
            <?php foreach($sortedFiles as $file) { ?>
                    <div class="avfile" data-avid="<?php echo Template::Q($file->id) ?>" >
                        <span class="name avheader<?php outputBool($file->av_all_good)?> "><?php echo Template::Q($file->path) ?></span>
                    <?php if(!$file->have_avresults) { ?>
                        <span class="desc">{tr:no_av_scans_performed}</span>
                    <?php } else { ?>
                        <table>
                            <tr class="avresultheader">
                                <th>{tr:performed}</th>
                                <th>{tr:result}</th>
                                <th>{tr:avname}</th>
                            </tr>
                        <?php foreach($file->scan_results as $res) { $resultdesc = passErrToDesc($res->passes,$res->error); ?>
                            <tr class="avresult">
                                <td class="created"><?php echo Template::Q(Utilities::formatDate($res->created)) ?></td>
                                <td class="result avresult<?php echo Template::Q($resultdesc) ?>"><?php echo Lang::tr($resultdesc) ?></td>
                                <td class="app_name"><?php echo presentAVName($res->name) ?></td>
                            </tr>
                        <?php } ?>
                        </table>
                    <?php } ?>
                    </div>
            <?php } ?>
                </div>
            </div>
        </div>
    </div>
</div>
    <?php } ?>


<div class="fs-download verify_email_to_download">
    <div class="container">
        <div class="row">
            <div class="col">
                <h2>{tr:verify_your_email_address_to_download}</h2>
                <table columns="2" border="0">
                    <col class="width25">
                    <col class="width75">
                    <tr>
                        <td>
                            <button href="#" class="verificationcodesendtoemail fs-button">
                                <i class="fa fa-paper-plane fa-lg"></i>
                                <span>{tr:send}</span>
                            </button>
                        </td>
                        <td class="verify_labels2">{tr:send_verification_code_to_your_email_address}</td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <p>{tr:then_enter_verification_code_below}</p>
                        </td>
                    </tr>
                    <tr class="verificationcodesendpage">
                        <td>
                            <button href="#" class="verificationcodesend verificationcodesendelement fs-button">
                                <i class="fa fa-unlock fa-lg"></i>
                                <span>{tr:verify}</span>
                            </button>
                        </td>
                        <td class="verify_labels2">
                            <input id="verificationcode" class="verificationcode verify_labels verificationcodesendelement" name="verificationcode" type="text"/>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="fs-download">
    <div class="container">        
        <div class="transfer" data-id="<?php echo Template::Q($transfer->id); ?>"></div>
        <div class="rid" data-id="<?php echo Template::Q($rid); ?>"></div>
        <div class="encrypted_metadata" id="encrypted_metadata"><?php echo Template::Q($transfer->encrypted_metadata) ?></div>
    </div>
</div>


<div class="transfer_is_encrypted not_displayed">
    <?php echo $isEncrypted ? 1 : 0;  ?>
</div>

<script type="text/javascript" src="{path:js/download_page.js}"></script>
