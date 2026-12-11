<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Services\GalleryService;

class Shortcode
{
    private GalleryService $galleryService;

    public function __construct()
    {
        $this->galleryService = new GalleryService();
    }

    public function register(): void
    {
        add_shortcode('bivomedia_gallery', [$this, 'renderGallery']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueForQueriedPosts']);
    }

    /**
     * Gallery CSS in <head> for posts that contain one, so it is styled on
     * first paint. Galleries elsewhere still load it when they render.
     */
    public function enqueueForQueriedPosts(): void
    {
        $posts = is_singular() ? [get_queried_object()] : ($GLOBALS['wp_query']->posts ?? []);

        /** @filter bivomedia/gallery_block_names Block names that render a BivoMedia gallery, so their CSS loads in the head. Pro adds its gallery block. Params: (string[] $names). */
        $blocks = array_filter((array) apply_filters('bivomedia/gallery_block_names', []), 'is_string');

        foreach ($posts as $post) {
            if (!$post instanceof \WP_Post) {
                continue;
            }

            if (has_shortcode($post->post_content, 'bivomedia_gallery') || $this->hasAnyBlock($blocks, $post)) {
                $this->galleryService->enqueueStyle();
                return;
            }
        }
    }

    /** @param string[] $blocks */
    private function hasAnyBlock(array $blocks, \WP_Post $post): bool
    {
        foreach ($blocks as $block) {
            if (has_block($block, $post)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array|string $atts WordPress passes '' for a bare [bivomedia_gallery]
     *                           before 6.5; the plugin supports 6.3.
     */
    public function renderGallery($atts): string
    {
        $atts = shortcode_atts(GalleryService::defaults(), is_array($atts) ? $atts : [], 'bivomedia_gallery');

        if (!GalleryService::authorCanView(absint($atts['folder']))) {
            return '';
        }

        // The service validates every attribute.
        return $this->galleryService->render($atts);
    }
}
