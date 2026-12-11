<template>
    <div class="bivomedia-no-access" role="alert">
        <span class="bivomedia-no-access-icon"><el-icon><Lock /></el-icon></span>
        <h2 class="bivomedia-no-access-title">{{ title }}</h2>
        <p class="bivomedia-no-access-text">{{ text }}</p>
        <el-button type="primary" @click="$router.push('/')">{{ $t('Go to Dashboard') }}</el-button>
    </div>
</template>

<script>
import { Lock } from '@element-plus/icons-vue';
import { $t } from '../../shared/i18n.js';

// Why a screen is closed, by the access it needs (route meta.access).
const REASONS = {
    admin: $t('Only administrators can use this screen.'),
    tools: $t('Cleanup and Usage are limited to administrators and the roles they allow under Permissions → Media tools. They work on the whole library, so anyone limited to selected folders can\'t use them.'),
};

/**
 * Shown in place of a screen the user may not use — when the client guard
 * says so, or when the server refuses the screen's first request (access
 * revoked while the page was open, a stale tab). One panel, one message,
 * one way out; never a working-looking form whose every save fails.
 */
export default {
    name: 'NoAccess',
    components: { Lock },
    props: {
        access: { type: String, default: '' },
        // True when the server refused after the page loaded: the rules
        // changed underneath the user rather than being wrong from the start.
        revoked: { type: Boolean, default: false },
    },
    computed: {
        title() {
            return this.revoked ? this.$t('Your access to this screen was removed') : this.$t("You don't have access to this screen");
        },
        text() {
            return REASONS[this.access] || this.$t('Ask an administrator if you need it.');
        },
    },
};
</script>
