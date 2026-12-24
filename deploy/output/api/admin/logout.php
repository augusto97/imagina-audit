<?php
/**
 * POST /api/admin/logout — cierra la sesión del panel.
 *
 * Solo toca la sesión si el navegador envió su cookie: al llamarlo desde otra
 * web no viaja (SameSite=Strict), y responder borrándola cerraría la sesión.
 */
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

if (Auth::hasSession()) Auth::logout();
Response::success();
