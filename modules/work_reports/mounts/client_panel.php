<?php
/**
 * Entry point for the client-profile mount.
 *
 * The panel was originally authored as a module view.  Keep the rendering in
 * that reusable component while exposing it through the canonical mounts/
 * directory required by the external-module manifest contract.
 */
require __DIR__ . '/../views/client_panel.php';
