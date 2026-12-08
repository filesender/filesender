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
 *  notice, this list of conditions and the following disclaimer.
 * *    Redistributions in binary form must reproduce the above copyright
 *  notice, this list of conditions and the following disclaimer in the
 *  documentation and/or other materials provided with the distribution.
 * *    Neither the name of AARNet, Belnet, HEAnet, SURF and UNINETT nor the
 *  names of its contributors may be used to endorse or promote products
 *  derived from this software without specific prior written permission.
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

/**
 * Command line scripts run without a request, but library code builds URLs
 * back to the site from the request environment. SimpleSAMLphp in particular
 * reads REQUEST_URI and HTTP_HOST and warns about a missing REQUEST_URI when
 * cron sends a mail. Fill both from the configured site so generated links
 * point at the installation instead of localhost.
 */
$site_url = (string)Config::get('site_url');
$site_hostname = (string)Config::get('site_hostname');
$site_host = $site_hostname ?: parse_url($site_url, PHP_URL_HOST);

if ($site_host && !array_key_exists('HTTP_HOST', $_SERVER)) {
    $_SERVER['HTTP_HOST'] = $site_host;
    $_SERVER['SERVER_NAME'] = $site_host;
}

if (!array_key_exists('REQUEST_URI', $_SERVER)) {
    $site_path = parse_url($site_url, PHP_URL_PATH);
    $_SERVER['REQUEST_URI'] = ($site_path ? rtrim($site_path, '/') : '') . '/';
}

if (!array_key_exists('HTTPS', $_SERVER) && parse_url($site_url, PHP_URL_SCHEME) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}
