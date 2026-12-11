import * as Vue from 'vue';
import { createApp } from 'vue';
import * as api from './api.js';
import {
    ElAlert,
    ElButton,
    ElCard,
    ElCheckbox,
    ElDialog,
    ElIcon,
    ElInput,
    ElInputNumber,
    ElLoadingDirective,
    ElMessage,
    ElRadio,
    ElSelect,
    ElSwitch,
    ElTag,
    ElTooltip,
} from 'element-plus';
// Only the components the pages use; the full library is ~900 KB. A new
// <el-*> tag needs its component and style added here (sub-components come
// with their parent).
import 'element-plus/es/components/alert/style/css';
import 'element-plus/es/components/button/style/css';
import 'element-plus/es/components/card/style/css';
import 'element-plus/es/components/checkbox/style/css';
import 'element-plus/es/components/dialog/style/css';
import 'element-plus/es/components/icon/style/css';
import 'element-plus/es/components/input/style/css';
import 'element-plus/es/components/input-number/style/css';
import 'element-plus/es/components/loading/style/css';
import 'element-plus/es/components/message/style/css';
import 'element-plus/es/components/message-box/style/css';
import 'element-plus/es/components/radio-button/style/css';
import 'element-plus/es/components/radio-group/style/css';
import 'element-plus/es/components/select/style/css';
import 'element-plus/es/components/switch/style/css';
import 'element-plus/es/components/tag/style/css';
import 'element-plus/es/components/tooltip/style/css';
import './scss/admin.scss';
import App from './App.vue';
import router from './router';
import store from './store';
import { installI18n } from '../shared/i18n.js';

const app = createApp(App);

[
    ElAlert, ElButton, ElCard, ElCheckbox, ElDialog, ElIcon, ElInput, ElInputNumber,
    ElRadio, ElSelect, ElSwitch, ElTag, ElTooltip,
].forEach((component) => app.use(component));
app.directive('loading', ElLoadingDirective);
app.use(router);
app.use(store);
installI18n(app);

app.config.globalProperties.$config = window.BivoMediaConfig || {};

// Clear wp-admin's admin bar (32px, 46px on small screens).
const TOAST_OFFSET = window.matchMedia('(max-width: 782px)').matches ? 58 : 44;

const withOffset = (options) => (typeof options === 'string'
    ? { message: options, offset: TOAST_OFFSET }
    : { offset: TOAST_OFFSET, ...options });

const message = (options) => ElMessage(withOffset(options));

['success', 'warning', 'info', 'error'].forEach((type) => {
    message[type] = (options) => ElMessage[type](withOffset(options));
});

message.closeAll = ElMessage.closeAll;

app.config.globalProperties.$message = message;

app.mount('#bivomedia_app');

// Pro's separately built bundle runs against this, api.js's exports, the
// globals above and the router's upgrade route names. Renaming or removing
// any of them needs a BIVOMEDIA_MODULE_API bump (bivomedia.php).
window.BivoMediaApp = { app, router, store, lib: { vue: Vue, api } };
