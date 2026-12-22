<script setup lang="ts">
// start page of a seller: what is done and what is still to do (profile, items, labels, handover)
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import { api } from '../api'
import { checklistSteps, type ChecklistStep } from '../checklist'
import { errorDialog } from '../dialogs'
import { session } from '../session'

const steps = ref<ChecklistStep[] | null>(null)

onMounted(async () => {
  try {
    const [auth, items] = await Promise.all([api.auth(), api.items()])
    session.profileComplete = !!auth.profile_complete
    steps.value = checklistSteps(session.profileComplete, items)
  } catch {
    errorDialog()
  }
})

/** the first step not done yet: highlighted */
const next = computed(() => steps.value?.findIndex((step) => !step.done) ?? -1)
const allDone = computed(() => !!steps.value && next.value === -1)
</script>

<template>
  <h1 class="mb-2">Checkliste</h1>
  <p class="text-muted mb-4">Hier siehst Du, was schon erledigt ist und was noch zu tun ist.</p>

  <div v-if="allDone" class="alert alert-success d-flex gap-3 align-items-center" role="status">
    <AppIcon name="success" :size="32" />
    <div>Alles erledigt, vielen Dank! Nach der Veranstaltung findest Du Deinen Erlös unter „Abrechnung“.</div>
  </div>

  <ol v-if="steps" class="list-group checklist" style="max-width: 48rem">
    <li v-for="(step, index) in steps" :key="step.to" class="list-group-item d-flex gap-3 align-items-center py-3"
        :class="{ 'border-primary border-2': index === next }">
      <AppIcon :name="step.done ? 'success' : 'circle'" :size="32" :inactive="!step.done"
               :title="step.done ? 'erledigt' : 'noch offen'" />
      <div class="flex-grow-1">
        <div class="fw-semibold" :class="{ 'text-muted': step.done }">{{ index + 1 }}. {{ step.title }}</div>
        <div class="small text-muted">{{ step.detail }}</div>
      </div>
      <!-- all buttons the same width, the arrow on the right -->
      <RouterLink :to="step.to" class="btn btn-sm text-nowrap d-inline-flex align-items-center justify-content-between gap-2 step-button"
                  :class="index === next ? 'btn-primary' : 'btn-outline-secondary'">
        {{ step.page }}
        <AppIcon name="chevron" :size="16" />
      </RouterLink>
    </li>
  </ol>
</template>

<style scoped>
.step-button {
  width: 7.5rem;
  flex-shrink: 0;
}
</style>
