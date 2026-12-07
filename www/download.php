<?php

/*
 * FileSender www.filesender.org
 * 
 * Copyright (c) 2009-2012, AARNet, Belnet, HEAnet, SURF, UNINETT
 * All rights reserved.
 * 
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 * 
 * *	Redistributions of source code must retain the above copyright
 * 	notice, this list of conditions and the following disclaimer.
 * *	Redistributions in binary form must reproduce the above copyright
 * 	notice, this list of conditions and the following disclaimer in the
 * 	documentation and/or other materials provided with the distribution.
 * *	Neither the name of AARNet, Belnet, HEAnet, SURF and UNINETT nor the
 * 	names of its contributors may be used to endorse or promote products
 * 	derived from this software without specific prior written permission.
 * 
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

/* --------------------------------------------------------
 * download using PHP from a non web accessible folder
 * --------------------------------------------------------
 */
require_once('../includes/init.php');


try {
    
    // List of files to be downloaded
    if(!array_key_exists('files_ids', $_REQUEST))
        throw new DownloadMissingFilesIDsException();

    $files_ids = array_filter(array_map('trim', explode(',', $_REQUEST['files_ids'])));
    
    if(!count($files_ids))
        throw new DownloadMissingFilesIDsException();
    
    $good_files_ids = array_filter($files_ids, function($id) {
        return preg_match('/^[0-9]+$/', $id) && ((int) $id > 0);
    });
    
    if(count($files_ids) != count($good_files_ids))
        throw new DownloadBadFilesIDsException(array_diff($files_ids, $good_files_ids));

    
    if(array_key_exists('token', $_REQUEST)) {
        // Token on get request
        $token = $_REQUEST['token'];
        
        if(!Utilities::isValidUID($token))
            throw new TokenHasBadFormatException($token);

        try {
            // Getting recipient from the token
            $recipient = Recipient::fromToken($token); // Throws
        } catch (RecipientNotFoundException $e) {
            throw new TransferPresumedExpiredException();
        }
        
        // Getting associated transfer 
        $transfer = $recipient->transfer;

        if ($transfer->isExpired() || $transfer->status == TransferStatuses::CLOSED) {
            throw new TransferPresumedExpiredException();
        }
        
        // $recipient
        if( Utilities::isTrue(Config::get('download_verification_code_enabled'))) {
            $otp = DownloadOneTimePassword::mostRecentForDownload( $transfer, $recipient );
            if( !$otp->verified) {
                throw new RestDataStaleException('transfer = '.$transfer->id);
            }
        }
    
        if( Config::get('log_authenticated_user_download_by_ensure_user_as_recipient')) {
            if( Auth::isRegularUser()) {
                $user = Auth::user();
                $email = $user->email;
                if( !$email ) {
                    $email = $user->saml_user_identification_uid;
                }
                
                if (Utilities::validateEmail($email)) {
                    $found = false;
                    foreach($transfer->recipients as $r) {
                        if( $r->email == $email ) {
                            $recipient = $r;
                            $found = true;
                            break;
                        }
                    }
                    if( !$found ) {
                        $recipient = $transfer->addRecipient($email);
                    }
                } else {
                    Logger::warn('download: could not resolve caller email, not adding recipient');
                }
               
                $token = $recipient->token;
            }
        }
        
    } elseif(Auth::isAuthenticated() && !Auth::isGuest()) {
        // Direct owner/admin download
        if(!Auth::isAdmin()) {
            $not_owned_files = array();
            foreach($files_ids as $fid)
                if(!Auth::user()->is(File::fromId((int)$fid)->transfer->owner))
                    $not_owned_files[] = $fid;
            
            if(count($not_owned_files))
                throw new DownloadBadFilesIDsException($not_owned_files);
        }
        
        $transfer = File::fromId((int)$files_ids[0])->transfer;
        $recipient = null;
                
    } else
        throw new TokenIsMissingException();

    // Closing a transfer deletes its file data from storage, while the
    // transfer and its recipient tokens stay behind for the audit logs. Without
    // this check the download proceeds and fails in the storage layer instead of
    // telling the downloader that the transfer is gone.
    if($transfer->isExpired() || $transfer->status == TransferStatuses::CLOSED)
        throw new TransferPresumedExpiredException();

    
    // Are all files from the transfer ?
    $not_from_transfer = array();
    foreach($files_ids as $fid)
        if(!File::fromId((int)$fid)->transfer->is($transfer))
            $not_from_transfer[] = $fid;
    
    if(count($not_from_transfer))
        throw new DownloadBadFilesIDsException($not_from_transfer);
    
    // Needed to prevent the download from timing out.
    set_time_limit(0);
    
    // Close session to avoid simultaneous requests from being locked
    session_write_close();
    
    // Ensure transaction id
    $transaction_id = '';
    if(array_key_exists('transaction_id', $_REQUEST))
        $transaction_id = $_REQUEST['transaction_id'];

    if(!$transaction_id || !Utilities::isValidUID($transaction_id)) {
        $transaction_id = Utilities::generateRandomUID();
        header('Location: '.Utilities::http_build_query(array_merge($_REQUEST, ['transaction_id' => $transaction_id]), 'download.php?'));
        exit;
    }

    $recently_downloaded = false;
    // Check if file set has already been downloaded over the last hour
    if( Config::get('logs_limit_messages_from_same_ip_address')) {
        $recently_downloaded = $recipient ? AuditLog::clientRecentlyDownloaded($recipient, $files_ids) : false;
    }

    $archive_format_selected = false;
    $archive_format = "zip";
    if( isset($_REQUEST["archive_format"])) {
        if( $_REQUEST["archive_format"] == "zip" ) {
            $archive_format_selected = true;
        }
        if( $_REQUEST["archive_format"] == "tar" ) {
            $archive_format_selected = true;
            $archive_format = "tar";
        }
    }

    if(count($files_ids) > 1 || $archive_format_selected) { 
        // Archive download
        $ret = downloadArchive($transfer, $recipient, $files_ids, $recently_downloaded,$archive_format);
    } else {
        // Single file download
        $ret = downloadSingleFile($transfer, $recipient, $files_ids[0], $recently_downloaded);
    }
    
    if($ret['result'] && $recipient)
        manageOptions($ret, $transfer, $recipient, $recently_downloaded);
    
} catch (Exception $e) {
    // The exception page reads the exception back out of the session, but a
    // download over a recipient token never authenticates, so no session was
    // started and $_SESSION does not exist. Writing to it then throws a
    // TypeError from inside the error handler itself, which is how an expired
    // link turns into a blank page and how the original exception goes
    // missing.
    //
    // Once the file body has started streaming the headers are gone and
    // neither the session cookie nor the redirect can still be sent, so there
    // is nothing useful left to do here. The exception is logged by
    // LoggingException either way, so skipping this costs no diagnostics.
    if (!headers_sent()) {
        Auth::ensure_php_session();

        if (!isset($_SESSION['exception']) || !is_array($_SESSION['exception']))
            $_SESSION['exception'] = [];

        $_SESSION['exception'] = array_slice($_SESSION['exception'], -4);

        $sid = uniqid();
        $_SESSION['exception'][$sid] = $e;

        $path = GUI::path() . '?s=exception&sid=' . $sid;
        header('Location: ' . $path);
    }
}


/**
 * Allows to set an archive to be downloaded
 * 
 * @param Transfer $transfer: the transfer containing the files
 * @param Recipient $recipient
 * @param Array $files_ids: list of files ids
 * 
 * @return boolean: true if succes, false otherwise
 */
function downloadArchive($transfer, $recipient, $files_ids, $recently_downloaded, $archive_format) {

    
    // Creating the zipper
    $zipper = new Archiver($archive_format);
    
    // Adding all files
    $files = array();
    foreach ($files_ids as $fileId) {
        $file = File::fromId($fileId);
        $files[] = $file;
        $zipper->addFile($file);
    }

    $size = -1;
    $time = time();
    
    Logger::info('User started archive download ('.count($files).' files, '.$size.' bytes)');
    
    // Send the ZIP
    $auditlog = null;
    if(!$recently_downloaded)
        $auditlog = Logger::logActivity(LogEventTypes::ARCHIVE_DOWNLOAD_STARTED, $transfer, $recipient);
    if($transfer->needForward('from'))
        ForwardAnotherServer::recordActivityTransfer(LogEventTypes::ARCHIVE_DOWNLOAD_STARTED, $transfer, $auditlog, $recipient);
    
    $result = $zipper->streamArchive($recipient);
    
    $auditlog = null;
    if(!$recently_downloaded)
        $auditlog = Logger::logActivity(LogEventTypes::ARCHIVE_DOWNLOAD_ENDED, $transfer, $recipient);
    if($transfer->needForward('from'))
        ForwardAnotherServer::recordActivityTransfer(LogEventTypes::ARCHIVE_DOWNLOAD_ENDED, $transfer, $auditlog, $recipient);
    
    Logger::info('User download archive ('.count($files).' files, '.$size.' bytes, '.(time() - $time).' seconds)');
    
    return array('result' => $result, 'files' => $files);
}


/**
 * Allows download a single file
 * 
 * @param Transfer $transfer: the transfer containing the files
 * @param Recipient $reciipient: the recipient of the transfer
 * @param Array $files_ids: list of files ids
 * 
 * @return boolean: true if succes, false otherwise
 */
function downloadSingleFile($transfer, $recipient, $file_id, $recently_downloaded) {
    
    $file = File::fromId($file_id);
    
    if(!$file->transfer->is($transfer))
        throw new FileNotFoundException(array('transfer_id : ' . $transfer->id, 'file_id : ' . $file_id));

    $ranges = null;
    // Size of the stored body (ciphertext size for encrypted transfers)
    $total_size = ($transfer->options['encryption'] == 1) ? $file->encrypted_size : $file->size;
    if (array_key_exists('HTTP_RANGE', $_SERVER) && $_SERVER['HTTP_RANGE']) {
        try {
            Logger::info('User restarted download of '.$file.' with explicit range '.$_SERVER['HTTP_RANGE']);
            if (preg_match('/bytes\s*=\s*(.+)$/i', $_SERVER['HTTP_RANGE'], $m)) {
                $parts = array_map('trim', explode(',', $m[1]));
                foreach ($parts as $part) {
                    if (preg_match('/([0-9]+)?(?:-([0-9]+))?/', $part, $m)) {
                        if (!is_numeric($m[1]) && !is_numeric($m[2]))
                            throw new DownloadInvalidRangeException($part);

                        $start = is_numeric($m[1]) ? (int) $m[1] : null;
                        $end = ((count($m) > 2) && is_numeric($m[2])) ? (int) $m[2] : null;

                        // RFC 9110 14.1.2: missing or too large last-pos means the last byte
                        if (is_null($end) || $end >= $total_size)
                            $end = $total_size - 1;

                        if (is_null($start)) {
                            if ($end > 0) {
                                $start = 0;
                            } else if ($end < 0) {
                                $start = $file->size + $end;
                                $end = $file->size;
                            } else
                                throw new DownloadInvalidRangeException($part); // end can't be O
                        }

                        if ($start > $end)
                            throw new DownloadInvalidRangeException($part); // start can't be after or equal to end

                        $ranges[] = array('start' => $start, 'end' => $end);
                    } else
                        throw new DownloadInvalidRangeException($part);
                }
            } else
                throw new DownloadInvalidRangeException($_SERVER['HTTP_RANGE']);
        } catch (DownloadInvalidRangeException $e) {
            // Send 416 response if invalid range found
            header('HTTP/1.1 416 Requested Range Not Satisfiable');
            header('Content-Range: bytes */' . $file->size); // Required in 416.
            exit;
        }
    }

    ob_implicit_flush();

    $abort_handler = function() {
        if (!connection_aborted() && (connection_status() == CONNECTION_NORMAL))
            return;

        Logger::info('Seems that the user stopped downloading (not that reliable though ...)');

        die; // Stop pointless reading if user stopped downloading
    };
    register_shutdown_function($abort_handler);

    $read_range = function($range = null) use($file, $recipient, $abort_handler, $transfer, $total_size) {

        $abort_handler();

        $stream = Storage::getStream($file);
        if (!$stream) {
            $path = Storage::buildPath($file) . $file->uid;
            throw new ForwardException('Cannot read storage: '.$path);
        }

        $offset = $range ? $range['start'] : 0;
        $chunk_size = $file->chunk_size;
        $end = $file->size;

        if ($transfer->options['encryption'] == 1) {
            $end = $file->encrypted_size;
            $chunk_size = $file->crypted_chunk_size;
            stream_set_chunk_size($stream, $chunk_size);
        }
        if ($range) {
            $end = $range['end'];
        }
        
        for (; $offset < $end; ) {
            $remaining = $end - $offset + 1;
            $length = min($chunk_size, $remaining);
            
            Logger::debug('Send chunk at offset ' . $offset . ' with length ' . $length);

            // TODO Encryption seems to not like the streams at the moment, should fix this but have a workaround
            $do_not_use_stream = false;
            if( $transfer->options['encryption'] == 1 ) {
                if( strtolower(Config::get('storage_type')) == 'filesystem' ) {
                    $do_not_use_stream = true;
                }
            }

            if( $do_not_use_stream ) {
                $data = $file->readChunk($offset, $length);
                if ($data === null || $data === '')
                    break;
                echo $data;
                $offset += strlen($data);
            } else {
                $data = stream_get_contents($stream, $length, $offset);
                if ($data === false) {
                    Logger::error('Download of file ' . $file->id . ' failed while reading at offset ' . $offset);
                    throw new StorageFilesystemCannotReadException('download read failed at offset ' . $offset);
                }
                if ($data === '')
                    break;
                echo $data;
                $offset += strlen($data);
            }
            
            // TODO Log download progress ?
            
            $abort_handler();
        }
        fclose($stream);
        
        // $offset advances in chunk_size steps and overshoots the end of the range,
        // so it cannot tell whether the range reached the end of the file.
        // Only a range that covers the last byte completes the download.
        if (!$range)
            return true;
        if ($transfer->options['encryption'] == 1) {
            // Encrypted ranges are addressed by the client using plain
            // chunk_size offsets (chunkid * chunk_size), not the stored
            // crypted_chunk_size layout. For a file spanning several chunks,
            // the request for the last chunk therefore never reaches
            // encrypted_size - 1. Consider the download complete when the
            // requested range starts in the last chunk.
            $last_chunk_start = (int) floor(max($file->size - 1, 0) / $file->chunk_size) * $file->chunk_size;
            return ($range['start'] >= $last_chunk_start);
        }
        return ($range['end'] >= $total_size - 1);
    };

    if($recipient) {
        $recipient->recordActivity();
    }
    
    $done = false;
    
    $time = time();
    $size = 0;
    
    if ($ranges)
        header('HTTP/1.1 206 Partial Content'); // Must send HTTP header before anything else

    $etagranges = '';
    if ($ranges) {
        foreach ($ranges as $range) {
            $etagranges .= '__rs_' . $range['start'] . '_e_' . $range['end'];
        }
    }
    
    header('Content-Transfer-Encoding: binary');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $transfer->created) . ' GMT');
    header('ETag: "t' . $transfer->id . '_f' . $file->id . '_s' . $file->size . '_ranges_' . $etagranges . '"' );
    header('Connection: close');
    header('Cache-control: no-store, max-age=0');
    header('Pragma: private');
    header('Expires: 0');
    
    if ($ranges) {
        Logger::info('User restarted download of '.$file.' from offset '.$ranges[0]['start']);

        $auditlog = null;
        if(!$recently_downloaded)
            $auditlog  = Logger::logActivity(LogEventTypes::DOWNLOAD_RESUMED, $file);
        if($transfer->needForward('from'))
            ForwardAnotherServer::recordActivityFile(LogEventTypes::DOWNLOAD_RESUMED, $file, $auditlog);
        
        if (count($ranges) == 1) { // Single range
            $range = array_shift($ranges);

            header('Content-Type: ' . $file->mime_type);
            header('Content-Length: ' . ($range['end'] - $range['start'] + 1));
            header('Content-Range: bytes ' . $range['start'] . '-' . ($range['end'] - 1) . '/' . $file->size);
            
            // Read range data
            $done = $read_range($range);
            $size += $range['end'] - $range['start'] + 1;
        } else { // Multiple ranges
            $length = 0;
            foreach ($ranges as $range)
                $length += $range['end'] - $range['start'] + 1;
            
            $boundary = 'range_boundary_t' . $transfer->id . '_f' . $file->id . '_s' . $file->size . '_' . uniqid();
            header('Content-Type: multipart/byteranges; boundary=' . $boundary);
            header('Content-Length: ' . $length);
            
            foreach ($ranges as $range) {
                echo '--' . $boundary . "\n";
                echo 'Content-Type: ' . $file->mime_type . "\n";
                echo 'Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $file->size . "\n";
                echo "\n";
                
                // Read range data
                $done = $read_range($range);
                $size += $range['end'] - $range['start'] + 1;
                
                echo "\n";
            }
            
            echo '--' . $boundary . '--';
        }
    } else {
        header('Content-Type: ' . $file->mime_type);
        
        // UTF8 filename handling
        $ua = array_key_exists('HTTP_USER_AGENT', $_SERVER) ? $_SERVER['HTTP_USER_AGENT'] : '';
        if(preg_match('`msie (7|8)`i', $ua) && !preg_match('`opera`i', $ua)) {
            // IE7, IE8 but not opera that MAY match
            header('Content-Disposition: attachment; filename='.rawurlencode($file->name));
            
        } else if(preg_match('`android`i', $ua)) {
            // Android OS
            $name = preg_replace('`[^a-z0-9\._\-\+,@£\$€!½§~\'=\(\)\[\]\{\}]`i', '_', $file->name);
            header('Content-Disposition: attachment; filename="'.$name.'"');
            
        } else {
            // All others, see RFC 5987
            header('Content-Disposition: attachment; filename="'.$file->name.'"; filename*=UTF-8\'\''.rawurlencode($file->name));
        }
        
        if($transfer->options['encryption'] == 1){
            header('Content-Length: ' . $file->encrypted_size);
        }else{
            header('Content-Length: ' . $file->size);
        }

        // Edge doesn't seems to like ranges on large files
        if (preg_match('/Edg/', $ua) === 1) {
            header('Accept-Ranges: none');
        } else {
            header('Accept-Ranges: bytes');
        }        

        // Don't bother reading file chunks off disk if we are only doing a HEAD
        if ($_SERVER['REQUEST_METHOD']=='HEAD')
            return array('result' => true, 'files' => array($file));

        // Read data (no range means all file)
        Logger::info('User started to download '.$file);

        $auditlog = null;
        if(!$recently_downloaded)
            $auditlog = Logger::logActivity(LogEventTypes::DOWNLOAD_STARTED, $file, $recipient);
        if($transfer->needForward('from'))
            ForwardAnotherServer::recordActivityFile(LogEventTypes::DOWNLOAD_STARTED, $file, $auditlog, $recipient);
        
        $read_range();
        $done = true;
        $size += $file->size;
    }
    
    if($done) {
        Logger::info('User downloaded file or file ranges ('.$size.' bytes, '.(time() - $time).' seconds)');

        $auditlog = null;
        if(!$recently_downloaded) {
            $auditlog = Logger::logActivity(LogEventTypes::DOWNLOAD_ENDED, $file, $recipient);
        }
        if($transfer->needForward('from'))
            ForwardAnotherServer::recordActivityFile(LogEventTypes::DOWNLOAD_ENDED, $file, $auditlog, $recipient);

    }
    
    return array('result' => $done, 'files' => array($file));
}


function manageOptions($ret, $transfer, $recipient, $recently_downloaded = false) {

    if( !empty($_SERVER['HTTP_X_FILESENDER_ENCRYPTED_ARCHIVE_DOWNLOAD']) && $_SERVER['HTTP_X_FILESENDER_ENCRYPTED_ARCHIVE_DOWNLOAD'] == 'true' ) {
    
        $archiveList = $_SERVER['HTTP_X_FILESENDER_ENCRYPTED_ARCHIVE_CONTENTS'];
        if( $transfer && 
            $transfer->is_encrypted &&
            strlen($archiveList))
        {
            // user data MUST be list of numbers only
            if (preg_match("/^[0-9,]+$/", $archiveList)) {        

                $files = array();
                $files_ids = array_filter(array_map('trim', explode(',', $archiveList)));
                
                foreach ($files_ids as $fileId) {
                    $file = File::fromId($fileId);
                    // no trying to sneak in files that are not in this transfer.
                    if( $file->transfer_id != $transfer->id ) {
                        Logger::nefarious("a fileid was supplied for a encrypted archive download that did not belong to the transfer");
                        return;
                    }
                    $files[] = $file;
                }
                
                $ret['files'] = $files;
            } else {
                Logger::nefarious("badly formed header HTTP_X_FILESENDER_ENCRYPTED_ARCHIVE_CONTENTS");
            }
        }
        else
        {
            if( !$transfer || !$transfer->is_encrypted ) {
                Logger::nefarious("attempt to set a ENCRYPTED_ARCHIVE_DOWNLOAD on a normal transfer");
            }
                
            // not last file of encrypted archive.
            return;
        }
    }

    if ($transfer->getOption(TransferOptions::ENABLE_RECIPIENT_EMAIL_DOWNLOAD_COMPLETE)) {
        if (array_key_exists('notify_upon_completion', $_REQUEST)
            && (bool) $_REQUEST['notify_upon_completion']) {

            // $recipient->email is empty for a link transfer, where the sender never
            // entered addresses. The download page still offers the "notify me when
            // the download completes" checkbox to such a downloader, so this branch is
            // reached with nowhere to send to. The owner is covered separately by the
            // files_downloaded mail below, so skipping here loses no notification.
            if($recipient->email) {
                try {
                    // do not email too often
                    TranslatableEmail::rateLimit( true, 'download_complete', $recipient, $transfer );

                    // Notify file download
                    ApplicationMail::quickSend('download_complete', $recipient, $ret);
                }
                catch ( RateLimitException $e ) {
                    // we hit a rate limit so do not email this time
                }
            }
        }
    }
    
    // Only notify owner if client did not download the same set of files over the last
    // period to avoid multiple notifications in case of multiple resume from dumb downloader
    if ($transfer->getOption(TransferOptions::EMAIL_DOWNLOAD_COMPLETE) && !$recently_downloaded) {
        try {
            // do not email too often
            TranslatableEmail::rateLimit( true, 'files_downloaded', $transfer->owner, $transfer);
            ApplicationMail::quickSend('files_downloaded', $transfer->owner, $ret, array('recipient' => $recipient));
        }
        catch ( RateLimitException $e ) {
            // we hit a rate limit so do not email this time
        }
    }
    if($transfer->needForward('from'))
        ForwardAnotherServer::recordActivityTransfer(LogEventTypes::DOWNLOAD_ENDED, $transfer, null, $recipient, $ret['files']);
}
