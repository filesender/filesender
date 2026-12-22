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
 *
 * ----------------------------------------------------------------------
 *
 * Report and (optionally) repair transfers that never finished uploading.
 *
 * A transfer can hold every byte and still sit in status 'uploading' because
 * the completion calls never reached the server. It can also hold a hole in a
 * file (a chunk that never landed) and be deleted by the cleanup cron without
 * anyone noticing. This script reports both classes and offers guarded
 * repair actions for them.
 *
 * Report (default, read-only):
 *   php scripts/admin/transfers.php
 *   php scripts/admin/transfers.php --state=uploading --older-than=24
 *   php scripts/admin/transfers.php --verify --json
 *
 * Run as the same user as the cleanup cron (the web server user, e.g.
 * www-data) so that PHP TLS trust and storage access match the application
 * environment - cron.php is invoked the same way.
 *
 * Actions (dry run unless --apply):
 *   php scripts/admin/transfers.php --promote
 *   php scripts/admin/transfers.php --promote --apply
 *   php scripts/admin/transfers.php --close --apply
 *
 * Options:
 *   --state=<s>[,<s>...]  statuses to include, default: created,started,uploading
 *   --older-than=<h>      only transfers with no activity for at least <h> hours
 *   --id=<n>              restrict to transfer #<n> (option may be repeated)
 *   --verify              verify incomplete files at the storage level in the
 *                         report as well (see below; without it the report
 *                         stays at the database level)
 *   --json                machine-readable report
 *   --promote             complete transfers whose every byte is verifiably
 *                         stored: mark the incomplete files complete and make
 *                         the transfer available
 *   --close               delete transfers instead of waiting for the cleanup
 *                         cron (Transfer::close() deletes not-yet-available
 *                         transfers, exactly like the cron's expiry path)
 *   --apply               perform the selected action; without it everything
 *                         is a dry run that only reports
 *
 * Safety model of --promote:
 *   - only transfers whose status is exactly 'uploading' are touched
 *   - every not-yet-completed file is verified at the storage level first:
 *     for CloudS3 the full object inventory of the file (object count, key
 *     set and byte total) must match the file row
 *   - if any file fails verification the transfer is skipped untouched and
 *     the script exits non-zero; such a transfer holds a hole and its sender
 *     must re-upload, promoting it would publish a corrupt file
 *   - the write path is idempotent: File::complete() and makeAvailable()
 *     no-op when the respective step is already done
 */

require_once(dirname(__FILE__) . '/../../includes/init.php');

Logger::setProcess(ProcessTypes::CRON);

// ------------------------------------------------------------------ options
$states    = array(TransferStatuses::CREATED, TransferStatuses::STARTED, TransferStatuses::UPLOADING);
$olderThan = 0;   // hours
$ids       = array();
$verify    = false;
$json      = false;
$promote   = false;
$close     = false;
$apply     = false;

foreach (array_slice($_SERVER['argv'], 1) as $arg) {
    if (preg_match('/^--state=([a-z,]+)$/', $arg, $m)) {
        $states = array_filter(array_map('trim', explode(',', $m[1])));
    } else if (preg_match('/^--older-than=([0-9.]+)$/', $arg, $m)) {
        $olderThan = (float)$m[1];
    } else if (preg_match('/^--id=([0-9]+)$/', $arg, $m)) {
        $ids[] = (int)$m[1];
    } else if ($arg == '--verify') {
        $verify = true;
    } else if ($arg == '--json') {
        $json = true;
    } else if ($arg == '--promote') {
        $promote = true;
    } else if ($arg == '--close') {
        $close = true;
    } else if ($arg == '--apply') {
        $apply = true;
    } else {
        fwrite(STDERR, 'Unknown option: ' . $arg . "\n");
        exit(1);
    }
}

if ($promote && $close) {
    fwrite(STDERR, "--promote and --close are mutually exclusive\n");
    exit(1);
}

$knownStates = array(
    TransferStatuses::CREATED, TransferStatuses::STARTED, TransferStatuses::UPLOADING,
    TransferStatuses::AVAILABLE, TransferStatuses::CLOSED,
);
foreach ($states as $s) {
    if (!in_array($s, $knownStates)) {
        fwrite(STDERR, 'Unknown state: ' . $s . "\n");
        exit(1);
    }
}

// Mirror Transfer::allFailed(): the cleanup window comes from the deployment's
// config and purging is skipped entirely when it is unset or 0. Never assume
// a default here.
$cleanupDays = (int)Config::get('failed_transfer_cleanup_days');

// ------------------------------------------------------------------ selection
$bind = array();
$parts = array();
$ph = array();
foreach (array_values($states) as $i => $s) {
    $ph[] = ':state' . $i;
    $bind[':state' . $i] = $s;
}
$parts[] = 'status IN (' . implode(',', $ph) . ')';

if ($olderThan > 0) {
    $parts[] = 'COALESCE(last_chunk_time, created) < :idlecutoff';
    $bind[':idlecutoff'] = date('Y-m-d H:i:s', time() - (int)round($olderThan * 3600));
}

if (count($ids)) {
    $parts[] = 'id IN (' . implode(',', $ids) . ')'; // ids are cast to int above
}

$transfers = Transfer::all(implode(' AND ', $parts) . ' ORDER BY created ASC', $bind);

// ------------------------------------------------------------------ verification
/**
 * Verify one not-yet-completed file at the storage level.
 *
 * Returns an info array with 'ok' (bool), 'detail' (human readable) and
 * 'stored' (bytes found). A file whose storage driver has no verifier here
 * verifies as failed: promoting must never be based on database state alone.
 *
 * @param File $file
 * @param Transfer $transfer
 *
 * @return array
 */
function transfers_admin_verify_file(File $file, Transfer $transfer) {
    $info = array('ok' => false, 'detail' => '', 'stored' => null);

    // Expected chunk count: the encrypted manifest knows it, else derive it
    // from the encrypted size and the transfer's chunk size.
    $expectedChunks = 0;
    if ($file->aead) {
        $manifest = json_decode(base64_decode($file->aead));
        if ($manifest && isset($manifest->chunkcount)) {
            $expectedChunks = (int)$manifest->chunkcount;
        }
    }
    if (!$expectedChunks && $file->encrypted_size > 0) {
        $expectedChunks = (int)ceil($file->encrypted_size / $transfer->crypted_chunk_size);
    }

    if ($expectedChunks == 0) {
        $info['ok'] = true;
        $info['detail'] = '0-byte file, nothing stored, trivially complete';
        $info['stored'] = 0;
        return $info;
    }

    if ($file->storage_class_name != 'StorageCloudS3') {
        $info['detail'] = 'storage driver "' . $file->storage_class_name . '" has no storage-level verifier here';
        return $info;
    }

    // Expected object keys are generated by the deployed naming function
    // itself, so the check cannot drift from what the application writes.
    $expectedKeys = array();
    for ($i = 0; $i < $expectedChunks; $i++) {
        $expectedKeys[StorageCloudS3::getObjectName($file, $i * $transfer->chunk_size)] = $i;
    }

    try {
        $client = StorageCloudS3::getClient();
        $bucket = StorageCloudS3::getBucketName($file);
        $prefix = StorageCloudS3::usingCustomBucketName($file) ? ($file->uid . '/') : '';

        $found = array();
        $stored = 0;
        foreach ($client->getIterator('ListObjects', array('Bucket' => $bucket, 'Prefix' => $prefix)) as $object) {
            $found[$object['Key']] = (int)$object['Size'];
            $stored += (int)$object['Size'];
        }
    } catch (Exception $e) {
        $info['detail'] = 'storage listing failed: ' . $e->getMessage();
        return $info;
    }

    $info['stored'] = $stored;

    $missingKeys = array_diff_key($expectedKeys, $found);
    $extraKeys = array_diff_key($found, $expectedKeys);

    $problems = array();
    if (count($missingKeys)) {
        $problems[] = count($missingKeys) . ' chunk object(s) missing, e.g. ' .
            implode(', ', array_slice(array_keys($missingKeys), 0, 3));
    }
    if ($stored != (int)$file->encrypted_size) {
        $problems[] = 'byte total mismatch: stored ' . $stored . ' != expected ' . (int)$file->encrypted_size;
    }
    if (count($extraKeys)) {
        $problems[] = count($extraKeys) . ' unexpected object(s) in prefix';
    }

    if (count($problems)) {
        $info['detail'] = implode('; ', $problems);
        return $info;
    }

    $info['ok'] = true;
    $info['detail'] = 'verified: all ' . $expectedChunks . ' chunk object(s) present, byte total matches';
    return $info;
}

// ------------------------------------------------------------------ report + actions
$report = array();
$skipped = 0;   // transfers an action refused to touch
$acted = 0;
$writeErrors = 0;

foreach ($transfers as $transfer) {
    $lastChunk = $transfer->last_chunk_time;
    if ($lastChunk && !is_numeric($lastChunk)) {
        $lastChunk = strtotime($lastChunk);
    }

    $purgeAt = null;
    if ($lastChunk && $cleanupDays > 0) {
        $purgeAt = $lastChunk + $cleanupDays * 86400;
    }

    $entry = array(
        'id' => (int)$transfer->id,
        'status' => $transfer->status,
        'user_email' => $transfer->user_email,
        'created' => date('Y-m-d H:i:s', $transfer->created),
        'expires' => date('Y-m-d H:i:s', $transfer->expires),
        'last_activity' => $lastChunk ? date('Y-m-d H:i:s', $lastChunk) : null,
        'size' => (int)$transfer->size,
        'files' => array(),
        'files_incomplete' => 0,
        'all_files_complete' => false,
        'completion_call_missing' => false,
        'cleanup_deletes_at' => $purgeAt ? date('Y-m-d H:i:s', $purgeAt) : null,
        'cleanup_overdue' => ($purgeAt && $purgeAt < time()) ? true : false,
        'verified' => null,
        'action' => null,
        'action_detail' => null,
    );

    $incomplete = array();
    foreach ($transfer->files as $file) {
        $f = array(
            'id' => (int)$file->id,
            'name' => $file->name,
            'size' => (int)$file->size,
            'upload_end' => $file->upload_end ? date('Y-m-d H:i:s', $file->upload_end) : null,
            'stored' => null,
            'verification' => null,
        );

        if ($file->upload_end) {
            $entry['files'][] = $f;
            continue;
        }

        $incomplete[] = $file;
        $entry['files_incomplete']++;

        if ($verify || $promote) {
            $info = transfers_admin_verify_file($file, $transfer);
            $f['stored'] = $info['stored'];
            $f['verification'] = $info['ok'] ? 'ok' : 'failed';
            $f['verification_detail'] = $info['detail'];
            if (!$info['ok']) {
                $entry['verified'] = false;
            }
        }

        $entry['files'][] = $f;
    }

    $entry['all_files_complete'] = !count($incomplete);
    $entry['completion_call_missing'] = ($transfer->status == TransferStatuses::UPLOADING && $entry['all_files_complete']);

    // A transfer that was never verified (no --verify, no --promote) keeps
    // 'verified' = null; promote always verifies, so null cannot occur there.
    if ($promote && $entry['verified'] === null) {
        $entry['verified'] = true;
    }

    // -------------------------------------------------------------- actions
    if ($promote) {
        if ($transfer->status != TransferStatuses::UPLOADING) {
            $entry['action'] = 'skipped';
            $entry['action_detail'] = 'status is "' . $transfer->status . '", only "uploading" transfers are promoted';
            $skipped++;
        } else if ($entry['verified'] === false) {
            $entry['action'] = 'refused';
            $entry['action_detail'] = 'storage verification failed for at least one file - the transfer holds a hole and must be re-uploaded';
            $skipped++;
        } else if (!$apply) {
            $entry['action'] = 'would promote';
            $entry['action_detail'] = $entry['all_files_complete']
                ? 'all files complete, only the transfer-level completion is missing (makeAvailable)'
                : count($incomplete) . ' file(s) verified as fully stored, would be marked complete, then makeAvailable';
        } else {
            try {
                foreach ($incomplete as $file) {
                    $file->complete(); // Storage::completeFile + upload_end + file_uploaded auditlog
                }
                $transfer = Transfer::fromId($transfer->id); // reload fresh state
                $transfer->makeAvailable();                  // status=available, transfer_available auditlog, mails per options
                $entry['action'] = 'promoted';
                $entry['action_detail'] = 'files marked complete and transfer made available';
                $acted++;
                Logger::info('Admin transfers script: ' . $transfer . ' promoted (files completed and made available)');
            } catch (Exception $e) {
                $entry['action'] = 'error';
                $entry['action_detail'] = $e->getMessage();
                $writeErrors++;
                Logger::error('Admin transfers script: promoting ' . $transfer . ' failed: ' . $e->getMessage());
            }
        }
    }

    if ($close) {
        if (!$apply) {
            $entry['action'] = 'would close';
            $entry['action_detail'] = ($transfer->status == TransferStatuses::AVAILABLE)
                ? 'close() would mark the available transfer closed'
                : 'close() would delete this not-yet-available transfer (same as the cleanup cron path)';
        } else {
            try {
                $id = $transfer->id;
                $status = $transfer->status;
                $transfer->close(); // deletes not-yet-available transfers, marks available ones closed
                $entry['action'] = 'closed';
                $entry['action_detail'] = ($status == TransferStatuses::AVAILABLE)
                    ? 'transfer marked closed'
                    : 'transfer deleted';
                $acted++;
                Logger::info('Admin transfers script: Transfer#' . $id . ' closed by operator (was "' . $status . '")');
            } catch (Exception $e) {
                $entry['action'] = 'error';
                $entry['action_detail'] = $e->getMessage();
                $writeErrors++;
                Logger::error('Admin transfers script: closing Transfer#' . $transfer->id . ' failed: ' . $e->getMessage());
            }
        }
    }

    $report[] = $entry;
}

// ------------------------------------------------------------------ output
if ($json) {
    echo json_encode(array(
        'generated_at' => date('Y-m-d H:i:s'),
        'cleanup_days' => $cleanupDays,
        'mode' => array('verify' => $verify, 'promote' => $promote, 'close' => $close, 'apply' => $apply),
        'transfers' => $report,
    ), JSON_PRETTY_PRINT) . "\n";
    exit($writeErrors ? 3 : ($skipped ? 2 : 0));
}

echo 'FileSender transfers report and repair' . "\n";
echo '  mode:          ' . ($promote ? 'promote' : ($close ? 'close' : 'report')) .
     ($apply ? ' (APPLY - writes!)' : ' (dry run)') . "\n";
echo '  statuses:      ' . implode(', ', $states) . "\n";
echo '  min idle:      ' . ($olderThan > 0 ? $olderThan . ' h' : 'none') . "\n";
echo '  cleanup days:  ' . ($cleanupDays > 0 ? $cleanupDays . ' (failed_transfer_cleanup_days)' : 'disabled (unset/0)') . "\n";
echo '  transfers:     ' . count($report) . "\n\n";

foreach ($report as $e) {
    echo 'Transfer #' . $e['id'] . '  ' . $e['status'] . '  ' . $e['user_email'] . "\n";
    echo '  created: ' . $e['created'] . '  expires: ' . $e['expires'] .
         '  last activity: ' . ($e['last_activity'] ?: 'never') . "\n";
    if ($e['cleanup_deletes_at']) {
        echo '  cleanup cron deletes it at: ' . $e['cleanup_deletes_at'] .
             ($e['cleanup_overdue'] ? '  (OVERDUE - next cron run removes it)' : '') . "\n";
    } else {
        echo '  cleanup cron: not applicable' . "\n";
    }
    echo '  files: ' . count($e['files']) . ', incomplete: ' . $e['files_incomplete'];
    if ($e['completion_call_missing']) {
        echo '  [all files complete - transfer-level completion call never arrived]';
    }
    echo "\n";

    foreach ($e['files'] as $f) {
        echo '  - #' . $f['id'] . '  ' . $f['name'] . ' (' . sprintf('%.1f', $f['size'] / 1048576) . ' MiB)' .
             '  upload_end: ' . ($f['upload_end'] ?: 'NOT SET') . "\n";
        if ($f['verification']) {
            echo '      storage: ' . $f['verification'] . ' - ' . $f['verification_detail'] . "\n";
        }
    }

    if ($e['action']) {
        echo '  ACTION: ' . $e['action'] . ' - ' . $e['action_detail'] . "\n";
    }
    echo "\n";
}

echo 'Summary: ' . count($report) . ' transfer(s)';
if ($promote || $close) {
    echo ', ' . $acted . ' ' . ($apply ? 'performed' : 'planned') . ', ' . $skipped . ' skipped';
}
echo "\n";

if (!$apply && ($promote || $close)) {
    echo 'Dry run - nothing written. Re-run with --apply to ' . ($promote ? 'promote' : 'close') . ".\n";
}

exit($writeErrors ? 3 : ($skipped ? 2 : 0));
