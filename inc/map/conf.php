<?php

require_once 'load_stores_coordinates.php';

function thd_get_carto_map_key()
{
    $key = function_exists('vip_get_env_var')
        ? vip_get_env_var('CARRERAS_CARTO_MAP_KEY', '')
        : getenv('CARRERAS_CARTO_MAP_KEY');

    return is_string($key) ? trim($key) : '';
}

function display_map()
{
    wp_enqueue_style('leaflet-styles', get_template_directory_uri() . '/css/leaflet.css');
    wp_enqueue_style('leaflet-marker', get_template_directory_uri() . '/css/MarkerCluster.css');
    wp_enqueue_style('leaflet-marker-default', get_template_directory_uri() . '/css/MarkerCluster.Default.css');
    wp_enqueue_style('map', get_template_directory_uri() . '/css/map.css');
    wp_enqueue_script('leaflet', get_template_directory_uri() . '/js/leaflet.js');
    wp_enqueue_script('leaflet-markergroup', get_template_directory_uri() . '/js/leaflet.markercluster.js');
    wp_enqueue_script('map', get_template_directory_uri() . '/js/map.js');
    wp_localize_script('map', 'map_vars', array(
        'theme_uri' => get_template_directory_uri(),
        'ajax_url' => admin_url('admin-ajax.php'),
        'carto_map_key' => thd_get_carto_map_key(),
        'stores' => get_vacancies_by_store()

    ));
    $output = '<div class="container"><div id="map"></div></div>';
    return $output; // Devuelve el contenido
}

add_shortcode('map_thd', 'display_map');

