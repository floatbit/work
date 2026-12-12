<script setup>
import { settingsSync, flushSettings } from './settings-storage.js'
</script>
<template><aside v-if="settingsSync.error" class="settings-sync-error" role="alert">{{settingsSync.error}} <button :disabled="settingsSync.saving" @click="flushSettings">{{settingsSync.saving?'Retrying…':'Retry now'}}</button></aside></template>
