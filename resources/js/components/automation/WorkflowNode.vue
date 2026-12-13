<script setup>
import { Handle, Position } from '@vue-flow/core';
import { TriangleAlert } from '../../../theme/icons.js';
import { t, tc } from '../../support/i18n.js';

// One step on the canvas. `data` is built by WorkflowCanvas.
defineProps({ data: Object });
</script>

<template>
    <div class="wb-node" :class="[`is-${data.kind}`, { 'has-errors': data.errors > 0 }]">
        <Handle v-if="data.kind !== 'trigger'" type="target" :position="Position.Top" class="wb-handle" />
        <div class="wb-node-head">
            <component :is="data.icon" data-icon-role="inline" aria-hidden="true" />
            <strong>{{ data.title }}</strong>
            <span v-if="data.errors" class="wb-badge" :title="tc(':count problem|:count problems', data.errors)"><TriangleAlert data-icon-role="badge" aria-hidden="true" />{{ data.errors }}</span>
        </div>
        <p v-if="data.summary" class="wb-node-summary">{{ data.summary }}</p>
        <span v-if="data.destructive" class="wb-destructive"><TriangleAlert data-icon-role="badge" aria-hidden="true" />{{ t('Destructive') }}</span>
        <template v-if="data.kind === 'condition'">
            <div class="wb-branches" aria-hidden="true"><span>{{ t('Yes') }}</span><span>{{ t('No') }}</span></div>
            <Handle id="true" type="source" :position="Position.Bottom" class="wb-handle is-yes" />
            <Handle id="false" type="source" :position="Position.Bottom" class="wb-handle is-no" />
        </template>
        <Handle v-else-if="data.kind !== 'flow' || !data.terminal" type="source" :position="Position.Bottom" class="wb-handle" />
    </div>
</template>
