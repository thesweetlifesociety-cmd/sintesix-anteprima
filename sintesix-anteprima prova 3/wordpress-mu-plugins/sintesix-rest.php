<?php
/**
 * Plugin Name: SINTESIX · Riflessioni e Curiosità leggibili dal nuovo sito
 * Description: Rende disponibili in sola lettura (REST API) i contenuti pubblicati di Riflessioni e Curiosità, così la Bacheca del nuovo sito li mostra. Non cambia nulla nell'amministrazione.
 */
if (!defined('ABSPATH')) exit;
add_filter('register_post_type_args', function ($args, $type) {
    if (in_array($type, array('riflessioni', 'curiosita'), true)) {
        $args['show_in_rest'] = true;
        $args['rest_base']    = $type;
    }
    return $args;
}, 20, 2);
// l'editor resta quello classico, come oggi
add_filter('use_block_editor_for_post_type', function ($usa, $type) {
    return in_array($type, array('riflessioni', 'curiosita'), true) ? false : $usa;
}, 20, 2);
