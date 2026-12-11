<?php
/**
 * Gallery template.
 *
 * Variables available:
 * @var string $gallery_id  Unique gallery DOM ID
 * @var string $layout      'grid' or 'masonry'
 * @var int    $columns     Number of columns
 * @var int    $gap         Gap in px
 * @var string $link        'lightbox', 'file', or 'none'
 * @var bool   $lightbox    Whether lightbox is enabled
 * @var array  $items       Gallery image items
 * @var array  $filters     Tags offered as filter tabs (may be empty)
 */

if (!defined('ABSPATH')) exit;

// Included from inside GalleryService, so these are locals of that method, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$filters = $filters ?? [];
?>
<div
    class="bivomedia-gallery-wrap"
    style="--bivomedia-g-cols:<?php echo esc_attr($columns); ?>;--bivomedia-g-gap:<?php echo esc_attr($gap); ?>px;"
>
    <?php if ($filters): ?>
        <div class="bivomedia-gallery-filters" role="group" aria-label="<?php esc_attr_e('Filter gallery', 'bivomedia'); ?>" data-bivomedia-filters="<?php echo esc_attr($gallery_id); ?>">
            <?php
            // What the status line announces for each tab, plural-aware here
            // since the script has no plural rules of its own.
            $all_count = count($items);
            /* translators: %s: number of images */
            $all_status = sprintf(_n('%s image', '%s images', $all_count, 'bivomedia'), number_format_i18n($all_count));
            ?>
            <button type="button" class="bivomedia-gallery-filters__btn is-active" data-bivomedia-filter="all" data-bivomedia-status="<?php echo esc_attr($all_status); ?>" aria-pressed="true">
                <span class="bivomedia-gallery-filters__label"><?php esc_html_e('All', 'bivomedia'); ?></span>
                <span class="bivomedia-gallery-filters__count"><?php echo esc_html(count($items)); ?></span>
            </button>

            <?php foreach ($filters as $filter): ?>
                <?php
                /* translators: 1: number of images, 2: tag name */
                $bivomedia_filter_status = sprintf(_n('%1$s image in %2$s', '%1$s images in %2$s', (int) $filter['count'], 'bivomedia'), number_format_i18n((int) $filter['count']), $filter['name']);
                ?>
                <button
                    type="button"
                    class="bivomedia-gallery-filters__btn"
                    data-bivomedia-filter="<?php echo esc_attr($filter['id']); ?>"
                    data-bivomedia-status="<?php echo esc_attr($bivomedia_filter_status); ?>"
                    aria-pressed="false"
                >
                    <span class="bivomedia-gallery-filters__label"><?php echo esc_html($filter['name']); ?></span>
                    <span class="bivomedia-gallery-filters__count"><?php echo esc_html($filter['count']); ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div
        id="<?php echo esc_attr($gallery_id); ?>"
        class="bivomedia-gallery bivomedia-gallery--<?php echo esc_attr($layout); ?>"
        data-layout="<?php echo esc_attr($layout); ?>"
        data-cols="<?php echo esc_attr($columns); ?>"
    >
        <?php foreach ($items as $item): ?>
            <figure
                class="bivomedia-gallery__item"
                <?php if ($filters): ?>data-bivomedia-tags="<?php echo esc_attr(implode(' ', wp_list_pluck($item['tags'], 'id'))); ?>"<?php endif; ?>
            >
                <?php if ($link === 'lightbox'): ?>
                    <a
                        href="<?php echo esc_url($item['url']); ?>"
                        class="bivomedia-gallery__link bivomedia-lightbox-trigger"
                        data-gallery="<?php echo esc_attr($gallery_id); ?>"
                        data-title="<?php echo esc_attr($item['title']); ?>"
                        data-alt="<?php echo esc_attr($item['alt'] ?: $item['title']); ?>"
                        data-caption="<?php echo esc_attr($item['caption']); ?>"
                    >
                <?php elseif ($link === 'file'): ?>
                    <a href="<?php echo esc_url($item['url']); ?>" class="bivomedia-gallery__link" target="_blank" rel="noopener">
                <?php else: ?>
                    <span class="bivomedia-gallery__link bivomedia-gallery__link--static">
                <?php endif; ?>

                <img
                    src="<?php echo esc_url($item['src']); ?>"
                    alt="<?php echo esc_attr($item['alt'] ?: $item['title']); ?>"
                    width="<?php echo esc_attr($item['width']); ?>"
                    height="<?php echo esc_attr($item['height']); ?>"
                    <?php if ($item['srcset']): ?>
                    srcset="<?php echo esc_attr($item['srcset']); ?>"
                    sizes="<?php echo esc_attr($item['sizes']); ?>"
                    <?php endif; ?>
                    loading="lazy"
                    decoding="async"
                    class="bivomedia-gallery__img"
                />

                <?php if ($link === 'lightbox' || $link === 'file'): ?>
                    <span class="bivomedia-gallery__veil" aria-hidden="true"></span>
                <?php endif; ?>

                <?php if ($link === 'file'): ?>
                    <span class="bivomedia-gallery__sr"><?php esc_html_e('(opens in a new tab)', 'bivomedia'); ?></span>
                <?php endif; ?>

                <?php if ($link === 'lightbox' || $link === 'file'): ?>
                    </a>
                <?php else: ?>
                    </span>
                <?php endif; ?>

                <?php if (!empty($item['caption'])): ?>
                    <figcaption class="bivomedia-gallery__caption">
                        <?php echo esc_html($item['caption']); ?>
                    </figcaption>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>

    <?php if ($filters): ?>
        <p class="bivomedia-gallery__empty" hidden><?php esc_html_e('No images with this tag.', 'bivomedia'); ?></p>
        <p class="bivomedia-gallery__status" role="status" aria-live="polite"></p>
    <?php endif; ?>
</div>
