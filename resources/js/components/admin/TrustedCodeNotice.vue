<script setup>
import { ShieldAlert } from 'lucide-vue-next';
import { t } from '../../support/i18n.js';
</script>

<template>
    <p class="cx-notice is-warn" role="note">
        <ShieldAlert :size="17" aria-hidden="true" />
        <span>{{ t('A plugin with code is trusted code. It runs inside Clubarr with full access to your data, your files and your network. It is not sandboxed or isolated. Only install plugins from authors you trust. Themes and language packs contain no code, only data.') }}</span>
    </p>
</template>
