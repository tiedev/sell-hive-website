<script setup lang="ts">
// simple WYSIWYG editor (Tiptap) for the texts of the start page: v-model is the HTML; the backend cleans it with a
// whitelist (HtmlSanitizer), the editor offers only what passes it
import { onBeforeUnmount, watch } from 'vue'
import { EditorContent, useEditor } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'

const props = withDefaults(defineProps<{
  modelValue: string
  label: string // name of the text area for screen readers (aria-label)
  invalid?: boolean
  minHeight?: string
}>(), { invalid: false, minHeight: '8rem' })

const emit = defineEmits<{ 'update:modelValue': [html: string] }>()

const editor = useEditor({
  content: props.modelValue,
  extensions: [
    StarterKit.configure({
      heading: { levels: [3, 4] },
      code: false,
      codeBlock: false,
      link: { openOnClick: false, autolink: true, defaultProtocol: 'https', protocols: ['mailto'] },
    }),
  ],
  editorProps: {
    attributes: {
      class: 'rich-text form-control border-0 rounded-0 rounded-bottom',
      style: `min-height: ${props.minHeight}`,
      'aria-label': props.label,
      'aria-multiline': 'true',
      role: 'textbox',
    },
  },
  onUpdate: ({ editor: e }) => emit('update:modelValue', e.isEmpty ? '' : e.getHTML()),
})

// new value from outside (loaded or saved settings): into the editor, without an update event
watch(() => props.modelValue, (html) => {
  const e = editor.value
  if (e && html !== (e.isEmpty ? '' : e.getHTML())) {
    e.commands.setContent(html, { emitUpdate: false })
  }
})

onBeforeUnmount(() => editor.value?.destroy())

/** asks for the address of the link at the selection (empty: removes the link) */
function editLink(): void {
  const e = editor.value
  if (!e) {
    return
  }
  const previous = (e.getAttributes('link').href as string | undefined) ?? 'https://'
  const href = window.prompt('Adresse des Links (https://… oder mailto:…), leer: Link entfernen', previous)
  if (href === null) {
    return
  }
  const value = href.trim()
  if (value === '' || value === 'https://') {
    e.chain().focus().extendMarkRange('link').unsetLink().run()
  } else {
    e.chain().focus().extendMarkRange('link').setLink({ href: value }).run()
  }
}

interface Tool {
  label: string // shown on the button
  title: string // tooltip and name for screen readers
  class?: string
  active?: () => boolean
  disabled?: () => boolean
  run: () => void
}

const chain = () => editor.value!.chain().focus()
const groups: Tool[][] = [
  [
    { label: 'B', title: 'Fett (Strg+B)', class: 'fw-bold', active: () => !!editor.value?.isActive('bold'), run: () => chain().toggleBold().run() },
    { label: 'I', title: 'Kursiv (Strg+I)', class: 'fst-italic', active: () => !!editor.value?.isActive('italic'), run: () => chain().toggleItalic().run() },
    { label: 'U', title: 'Unterstrichen (Strg+U)', class: 'text-decoration-underline', active: () => !!editor.value?.isActive('underline'), run: () => chain().toggleUnderline().run() },
    { label: 'S', title: 'Durchgestrichen', class: 'text-decoration-line-through', active: () => !!editor.value?.isActive('strike'), run: () => chain().toggleStrike().run() },
  ],
  [
    { label: 'H1', title: 'Überschrift', active: () => !!editor.value?.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
    { label: 'H2', title: 'Kleine Überschrift', active: () => !!editor.value?.isActive('heading', { level: 4 }), run: () => chain().toggleHeading({ level: 4 }).run() },
  ],
  [
    { label: '• Liste', title: 'Aufzählung', active: () => !!editor.value?.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
    { label: '1. Liste', title: 'Nummerierte Liste', active: () => !!editor.value?.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
    { label: '„“', title: 'Zitat', active: () => !!editor.value?.isActive('blockquote'), run: () => chain().toggleBlockquote().run() },
    { label: '―', title: 'Trennlinie', run: () => chain().setHorizontalRule().run() },
  ],
  [
    { label: 'Link', title: 'Link setzen oder ändern', active: () => !!editor.value?.isActive('link'), run: editLink },
  ],
  [
    { label: '↶', title: 'Rückgängig (Strg+Z)', disabled: () => !editor.value?.can().undo(), run: () => chain().undo().run() },
    { label: '↷', title: 'Wiederholen (Strg+Y)', disabled: () => !editor.value?.can().redo(), run: () => chain().redo().run() },
  ],
]
</script>

<template>
  <div class="border rounded" :class="invalid ? 'border-danger is-invalid' : ''">
    <div class="btn-toolbar gap-1 p-1 border-bottom bg-body-tertiary rounded-top" role="toolbar"
         aria-label="Formatierung">
      <div v-for="(group, index) in groups" :key="index" class="btn-group btn-group-sm" role="group">
        <button v-for="tool in group" :key="tool.title" type="button" class="btn btn-outline-secondary"
                :class="[tool.class, { active: tool.active?.() }]" :title="tool.title" :aria-label="tool.title"
                :aria-pressed="tool.active ? tool.active() : undefined" :disabled="!editor || tool.disabled?.()"
                @mousedown.prevent @click="tool.run">
          {{ tool.label }}
        </button>
      </div>
    </div>
    <EditorContent :editor="editor" />
  </div>
</template>
