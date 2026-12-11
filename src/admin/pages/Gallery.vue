<template>
    <div class="bivomedia-gallery-page">
        <div class="bivomedia-page-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('Gallery Builder') }}</h2>
                <p class="bivomedia-page-kicker">
                    {{ $t('Pick a folder, tune the layout, then paste the shortcode into any post or page. The gallery stays in sync — add a file to the folder and it appears.') }}
                </p>
            </div>
        </div>
        <el-card class="bivomedia-panel" shadow="never">
            <GalleryPreview />
        </el-card>
    </div>
</template>

<script>
import GalleryPreview from '../components/GalleryPreview.vue';

export default {
    name: 'GalleryPage',
    components: { GalleryPreview },
};
</script>
