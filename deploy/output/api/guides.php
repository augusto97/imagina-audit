<?php
/**
 * GET /guides.php — guías de solución en el idioma de la pantalla, para el
 * informe técnico. Solo para el admin y los usuarios con cuenta: el informe
 * público no las muestra.
 */
require_once __DIR__ . '/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') Response::error(Translator::t('api.common.method_not_allowed'), 405);
if (!Auth::checkAuth()) UserAuth::requireAuth();
session_write_close();

Response::success(Guides::forReport(Translator::getLang()));
