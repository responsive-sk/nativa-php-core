<?php

declare(strict_types = 1);

/*
 * Lab-only CSRF bypass for synthetic benchmark POST requests.
 *
 * The Nativa kernel marks its own desktop runtime requests with the bare
 * NATIVELLA_INTERNAL server variable, which a header cannot forge. The Docker
 * lab sends POST /api/echo and POST /api/items without a browser session or
 * CSRF token, so this prepend marks every lab request as internal inside the
 * Nativa container only. It is never loaded by Laravel, Symfony or a normal
 * Nativa deployment.
 */
$_SERVER['NATIVELLA_INTERNAL'] = '1';
