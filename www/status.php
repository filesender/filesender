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
 * *    Redistributions of source code must retain the above copyright
 *      notice, this list of conditions and the following disclaimer.
 * *    Redistributions in binary form must reproduce the above copyright
 *      notice, this list of conditions and the following disclaimer in the
 *      documentation and/or other materials provided with the distribution.
 * *    Neither the name of AARNet, Belnet, HEAnet, SURF and UNINETT nor the
 *      names of its contributors may be used to endorse or promote products
 *      derived from this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS 'AS IS'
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

/**
 * Health and metrics endpoint.
 *
 * Answers the question a monitoring system actually asks: is this instance
 * able to serve requests, not merely is something listening on the port.
 *
 *   GET /status.php              json, 200 when healthy, 503 when not
 *   GET /status.php?format=prometheus   text exposition format
 *
 * It is deliberately not built on includes/init.php: that would start a
 * session, send an html content type and redirect to https, none of which a
 * probe behind a TLS terminator can use.
 */

define('FILESENDER_BASE', dirname(__DIR__));
require_once FILESENDER_BASE.'/classes/autoload.php';

if (!Config::get('status_endpoint_enabled')) {
    header('HTTP/1.0 404 Not Found');
    exit;
}

$format = isset($_GET['format']) ? strtolower((string) $_GET['format']) : 'json';

$database = false;
$database_error = null;

try {
    $s = DBI::prepare('SELECT 1');
    $s->execute(array());
    $database = ((int) $s->fetchColumn(0) === 1);
} catch (Exception $e) {
    // The message is not returned to the caller, only logged, so a probe does
    // not turn into a way to read database errors from outside.
    $database_error = $e->getMessage();
    Logger::warn('status endpoint: database check failed: '.$database_error);
}

$storage = array();

try {
    $usage = Storage::getUsage();
    if (is_array($usage)) {
        $storage = $usage;
    }
} catch (Exception $e) {
    Logger::warn('status endpoint: storage usage failed: '.$e->getMessage());
}

$healthy = $database;
$version = Version::CODE_VERSION;

if ($format === 'prometheus') {
    header('Content-Type: text/plain; version=0.0.4; charset=utf-8');

    echo "# HELP filesender_up 1 when the instance can serve requests\n";
    echo "# TYPE filesender_up gauge\n";
    echo 'filesender_up '.($healthy ? 1 : 0)."\n";

    echo "# HELP filesender_database_up 1 when the database answers\n";
    echo "# TYPE filesender_database_up gauge\n";
    echo 'filesender_database_up '.($database ? 1 : 0)."\n";

    echo "# HELP filesender_info Build information\n";
    echo "# TYPE filesender_info gauge\n";
    echo 'filesender_info{version="'.$version.'"} 1'."\n";

    foreach ($storage as $path => $info) {
        $label = is_array($info) && isset($info['path']) ? $info['path'] : $path;
        if (!is_array($info)) {
            continue;
        }
        if (isset($info['total_space'])) {
            echo '# TYPE filesender_storage_total_bytes gauge'."\n";
            echo 'filesender_storage_total_bytes{path="'.addslashes($label).'"} '.(int) $info['total_space']."\n";
        }
        if (isset($info['free_space'])) {
            echo '# TYPE filesender_storage_free_bytes gauge'."\n";
            echo 'filesender_storage_free_bytes{path="'.addslashes($label).'"} '.(int) $info['free_space']."\n";
        }
    }

    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!$healthy) {
    header('HTTP/1.0 503 Service Unavailable');
}

// The identity fields use the same sources as RestEndpointInfo, so a client
// that already reads the info endpoint sees the same names and values here.
$payload = array(
    'status' => $healthy ? 'ok' : 'unavailable',
    'version' => $version,
    'name' => Config::get('site_name'),
    'url' => Config::get('site_url'),
    'database' => $database,
    'time' => gmdate('c'),
);

if (count($storage)) {
    $payload['storage'] = array();
    foreach ($storage as $path => $info) {
        if (!is_array($info)) {
            continue;
        }
        $payload['storage'][] = array(
            'path' => isset($info['path']) ? $info['path'] : $path,
            'total_bytes' => isset($info['total_space']) ? (int) $info['total_space'] : null,
            'free_bytes' => isset($info['free_space']) ? (int) $info['free_space'] : null,
        );
    }
}

echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
