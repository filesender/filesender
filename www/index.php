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

try {
    require_once('../includes/init.php');

    Logger::setProcess(ProcessTypes::GUI);

    try { // At that point we can render exceptions using nice html
        $pre_header_template_exception = null;
        try {
            Auth::isAuthenticated(); // Preload auth state
            // Security that applies to all page requests
            Security::addHTTPHeaders();

            // if configured, ensure no nasty CSRF is going on
            Security::validateAgainstCSRF();
        } catch (Exception $e) {
            // Catch any of these exceptions so we can still print
            // the page header template before throwing the exception
            $pre_header_template_exception = $e;
            // Set the final HTTP status before any output starts: the header
            // template below sends the body, and after that a response code
            // can no longer be set (headers-already-sent warning, page ships
            // as HTTP 200 instead of 403).
            if ($e instanceof AuthUserNotAllowedException) {
                http_response_code(403);
            }
        }
        Template::display('!!header');

        if ($pre_header_template_exception !== null) {
            // The required-group check rejected this user. Render a real 403
            // page and drop the rejected session state: the rejected
            // attributes otherwise stay in the session, so re-throwing here
            // produced a 500 on every page load until the session expired and
            // no retry was possible. The menu/page/exception templates are
            // bypassed on purpose - their rendering can call Auth::user()
            // again and re-throw into the fatal fallback below.
            //
            // Session cleanup scope: the cached rejected attributes this
            // clears are the OIDC ones, the only backend whose per-request
            // required-groups check against session-cached user info can
            // loop, and the only one where a fresh login can plausibly
            // succeed (transient claim, membership changed since login).
            // SAML/Shibboleth re-derive the attributes live from their IdP
            // session on every request, so for them the 403 page below is
            // the correct terminal answer; a silent re-login would return
            // the same attributes anyway.
            if ($pre_header_template_exception instanceof AuthUserNotAllowedException) {
                // The 403 response code was already set before the header
                // template was sent (see the pre-header catch above).
                unset($_SESSION['oidc_user_info']);
                unset($_SESSION['oidc_access_token']);

                echo '<div style="margin:3em auto;max-width:40em;text-align:center;">' .
                     '<h1>403 - Access denied</h1>' .
                     '<p>Your account is not entitled to use this service.</p>' .
                     '<p><a href="/">Back to the start page</a> to sign in again.</p>' .
                     '</div>';

                Template::display('!!footer');
                exit;
            }

            // Throw any exception that occurred before the page header
            throw $pre_header_template_exception;
        }

        $page = GUI::currentPage();
        $vars = array();

        if(!GUI::isUserAllowedToAccessPage($page)) {
            if(Auth::isAuthenticated())
                throw new GUIAccessForbiddenException($page);

            GUI::currentPage('logon');
            $vars['access_forbidden'] = true;

            if(Config::get('auth_sp_autotrigger')) AuthSP::trigger();
        }

        // Service level AUP
        if( Config::get('service_aup_min_required_version') > 0 ) {

            $principal = Auth::getPrincipal();

            // If the user just "got a link" they are neither a guest
            // or a user of the system so we can't really ask them to
            // accept a service wide AUP because they have no account
            // to record that information into.
            if( $principal &&
                $principal->service_aup_accepted_version < Config::get('service_aup_min_required_version'))
            {
                // new service wide AUP to accept for this user/guest
                GUI::currentPage('service_aup');
            }
        }

        if(!in_array($page, array('maintenance'))) {
            Template::display('menu');
        }

        Template::display('page', array('vars' => $vars));

    } catch(Exception $e) {
        Template::display('exception', array('exception' => $e));
    }

    if(!(isset($page) && in_array($page, array('maintenance')))) {
        Template::display('!!footer');
    }

} catch(Exception $e) {
    // If all exceptions are catched as expected we should not get there
    die('An exception happened : '.$e->getMessage());
}
