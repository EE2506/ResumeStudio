<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { CvLayoutSection } from '@/types/cv';

const props = defineProps<{ sections: CvLayoutSection[]; disabled: boolean }>();
const dragging = ref<number | null>(null);
const announcement = ref('');

function move(index: number, destination: number) {
    const section = props.sections[index];
    if (
        props.disabled ||
        !section ||
        destination < 0 ||
        destination >= props.sections.length ||
        index === destination
    )
        return;
    props.sections.splice(index, 1);
    props.sections.splice(destination, 0, section);
    announcement.value = `${section.title} moved to position ${destination + 1}.`;
}

function startDrag(event: DragEvent, index: number) {
    dragging.value = index;
    event.dataTransfer?.setData('text/plain', '');
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
}

function drop(destination: number) {
    if (dragging.value !== null) move(dragging.value, destination);
    dragging.value = null;
}
</script>

<template>
    <details class="border-t px-5 py-5 sm:px-6">
        <summary class="cursor-pointer text-sm font-semibold">
            Section order and visibility
        </summary>
        <p class="mt-2 text-sm text-muted-foreground">
            Changes apply to the preview, PDF, and the next publication.
        </p>
        <p class="sr-only" role="status">{{ announcement }}</p>
        <ol class="mt-3 space-y-2">
            <li
                v-for="(section, index) in sections"
                :key="section.key"
                :class="{ 'bg-accent': dragging === index }"
                class="space-y-2 rounded-md border p-3"
                @dragover.prevent
                @drop.prevent="drop(index)"
            >
                <input
                    v-model="section.title"
                    :aria-label="`Heading at position ${index + 1}`"
                    class="h-10 w-full min-w-0 rounded-md border border-input bg-transparent px-2 text-sm"
                    required
                    maxlength="80"
                    :disabled="disabled"
                />
                <div class="flex flex-wrap items-center gap-2">
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="section.hidden"
                            type="checkbox"
                            :disabled="disabled"
                            :aria-label="`Hide ${section.title} section`"
                        />
                        Hide
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="disabled || index === 0"
                        :aria-label="`Move ${section.title} up`"
                        @click="move(index, index - 1)"
                        >Up</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="disabled || index === sections.length - 1"
                        :aria-label="`Move ${section.title} down`"
                        @click="move(index, index + 1)"
                        >Down</Button
                    >
                    <span
                        v-if="!disabled"
                        draggable="true"
                        aria-hidden="true"
                        class="ml-auto cursor-grab text-xs text-muted-foreground active:cursor-grabbing"
                        @dragstart="startDrag($event, index)"
                        @dragend="dragging = null"
                        >Drag</span
                    >
                </div>
            </li>
        </ol>
    </details>
</template>
