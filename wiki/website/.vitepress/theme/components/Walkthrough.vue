<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue';

const props = defineProps<{ video: string }>();

const frame = useTemplateRef('frame');
const dialog = useTemplateRef('dialog');
const closeButton = useTemplateRef('closeButton');
const isPlaying = ref(false);

const embed = computed(
    () => `https://www.youtube-nocookie.com/embed/${props.video}?autoplay=1&rel=0`,
);

const open = () => {
    isPlaying.value = true;
    dialog.value?.showModal();
};

// The loaded player takes the focus, which would break the Escape key.
const focusClose = () => closeButton.value?.focus();

const close = () => dialog.value?.close();

onMounted(() => {
    const demo = frame.value?.querySelector('video');

    if (!demo) {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        demo.pause();
        demo.controls = true;

        return;
    }

    // Autoplay needs the muted property, which navigation does not set.
    demo.muted = true;
    demo.play().catch(() => (demo.controls = true));
});
</script>

<template>
    <div ref="frame" class="walkthrough">
        <div class="walkthrough-bar" aria-hidden="true">
            <span class="walkthrough-dots"><i /><i /><i /></span>
            <span class="walkthrough-url">your-app.test/nimbus</span>
        </div>
        <div class="walkthrough-screen">
            <slot />
            <!--
                The demo is always dark, so we keep the button dark too. If scripting is
                off, we can't open the dialog, and the link takes readers over to the
                same video on YouTube, where they can still watch the walkthrough.
            -->
            <a
                class="walkthrough-button dark"
                :href="`https://www.youtube.com/watch?v=${video}`"
                target="_blank"
                rel="noopener"
                @click.prevent="open"
            >
                <span class="walkthrough-play"><span class="icon icon-play" /></span>
                Watch the walkthrough
            </a>
        </div>
        <!-- A click on the backdrop lands on the dialog element itself. -->
        <dialog
            ref="dialog"
            class="walkthrough-dialog"
            aria-label="Nimbus walkthrough video"
            @click.self="close"
            @close="isPlaying = false"
        >
            <div class="walkthrough-player">
                <iframe
                    v-if="isPlaying"
                    :src="embed"
                    title="Nimbus walkthrough"
                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                    allowfullscreen
                    @load="focusClose"
                />
            </div>
            <button ref="closeButton" type="button" class="bar-button" @click="close">
                Close
            </button>
        </dialog>
    </div>
</template>
