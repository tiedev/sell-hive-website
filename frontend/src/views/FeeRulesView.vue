<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '../api'
import { confirmDialog, errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import { centToEuroText, euroToCent, parseDecimal, priceStepTitle, stepEuroText } from '../itemValidation'
import type { FeePreview, FeeRule, FeeRuleInput, FeeRuleSaveResult, FeeType } from '../types'

const feeTypes: { type: FeeType; text: string }[] = [
  { type: 'listing', text: 'Einstellgebühr' },
  { type: 'sale', text: 'Verkaufsgebühr' },
]

function typeText(type: FeeType): string {
  return feeTypes.find((feeType) => feeType.type === type)?.text ?? type
}

/** prices (cent) for the example calculation below the rules */
const examplePrices = [100, 500, 1000, 2000, 5000, 8000, 10000]

const rules = ref<FeeRule[]>([])
const loaded = ref(false)
const examples = ref<FeePreview[]>([])

// rule in the form: id of the edited rule, 'new' for the new rule row, null if none is edited
const editing = ref<number | 'new' | null>(null)
const form = reactive({ type: 'listing' as FeeType, from: '', to: '', fixed: '', percent: '' })
const errors = reactive<Partial<Record<'from' | 'to' | 'fixed' | 'percent' | 'fee', string>>>({})
const saving = ref(false)

// own price for the calculation
const testPrice = ref('')
const testResult = ref<FeePreview | null>(null)

const ruleNumbers = computed(() => new Map(rules.value.map((rule, index) => [rule.id, index + 1])))

/** rows of the table: the rules, and the row of the new rule while it is entered */
const rows = computed(() => {
  const list: { key: string; number: number; rule: FeeRule | null }[] =
    rules.value.map((rule, index) => ({ key: `rule-${rule.id}`, number: index + 1, rule }))
  if (editing.value === 'new') {
    list.push({ key: 'new', number: list.length + 1, rule: null })
  }
  return list
})

onMounted(async () => {
  try {
    await reload()
  } catch {
    errorDialog()
  }
  loaded.value = true
})

async function reload(): Promise<void> {
  rules.value = await api.feeRules()
  examples.value = await api.feePreview(examplePrices)
  if (testResult.value) {
    await calculateTestPrice()
  }
}

function percentText(percent: number): string {
  return String(percent).replace('.', ',')
}

function rangeText(rule: FeeRuleInput): string {
  const from = rule.price_from === 0 ? 'ab 0 €' : `über ${formatPrice(rule.price_from)}`
  return rule.price_to === null ? from : `${from} bis ${formatPrice(rule.price_to)}`
}

function feeText(rule: FeeRuleInput): string {
  const parts = []
  if (rule.fixed_fee > 0) {
    parts.push(formatPrice(rule.fixed_fee))
  }
  if (rule.percent_fee > 0) {
    parts.push(`${percentText(rule.percent_fee)} %`)
  }
  return parts.join(' + ')
}

function startEdit(rule: FeeRule | null): void {
  clearErrors()
  if (rule) {
    editing.value = rule.id
    form.type = rule.type
    form.from = centToEuroText(rule.price_from)
    form.to = rule.price_to === null ? '' : centToEuroText(rule.price_to)
    form.fixed = centToEuroText(rule.fixed_fee)
    form.percent = percentText(rule.percent_fee)
  } else {
    editing.value = 'new'
    // new rule continues where the last listing fee rule ends
    const last = rules.value.filter((rule) => rule.type === 'listing').at(-1)
    form.type = 'listing'
    form.from = last?.price_to != null ? centToEuroText(last.price_to) : '0,00'
    form.to = ''
    form.fixed = '0,00'
    form.percent = '0'
  }
}

function cancelEdit(): void {
  editing.value = null
  clearErrors()
}

function clearErrors(): void {
  for (const key of Object.keys(errors) as (keyof typeof errors)[]) {
    delete errors[key]
  }
}

/** form -> rule for the backend, with the errors the backend would report */
function validate(): FeeRuleInput | null {
  clearErrors()
  const input: FeeRuleInput = {
    type: form.type,
    price_from: euroToCent(form.from),
    price_to: form.to.trim() === '' ? null : euroToCent(form.to),
    fixed_fee: euroToCent(form.fixed),
    percent_fee: parseDecimal(form.percent),
  }
  if (Number.isNaN(input.price_from)) {
    errors.from = 'Bitte einen Betrag in Euro eingeben, z. B. 5,00.'
  }
  if (input.price_to !== null && Number.isNaN(input.price_to)) {
    errors.to = 'Bitte einen Betrag in Euro eingeben oder leer lassen (ohne Obergrenze).'
  } else if (input.price_to !== null && input.price_to <= input.price_from) {
    errors.to = 'Muss größer als der Von-Betrag sein.'
  }
  if (Number.isNaN(input.fixed_fee)) {
    errors.fixed = 'Bitte einen Betrag in Euro eingeben, z. B. 0,50.'
  }
  if (Number.isNaN(input.percent_fee) || input.percent_fee > 100 || Math.round(input.percent_fee * 100) !== input.percent_fee * 100) {
    errors.percent = 'Bitte einen Prozentwert zwischen 0 und 100 mit höchstens 2 Nachkommastellen eingeben.'
  }
  if (!errors.fixed && !errors.percent && input.fixed_fee === 0 && input.percent_fee === 0) {
    errors.fee = 'Bitte einen festen und / oder einen prozentualen Wert angeben.'
  }
  return Object.keys(errors).length === 0 ? input : null
}

function showBackendErrors(result: FeeRuleSaveResult): void {
  const fields: [keyof FeeRuleSaveResult, keyof typeof errors][] =
    [['type', 'fee'], ['price_from', 'from'], ['price_to', 'to'], ['fixed_fee', 'fixed'], ['percent_fee', 'percent'],
      ['fee', 'fee']]
  for (const [field, key] of fields) {
    if (result[field] === 'invalid') {
      errors[key] = 'Ungültiger Wert.'
    }
  }
}

async function save(): Promise<void> {
  const input = validate()
  if (!input || saving.value) {
    return
  }
  saving.value = true
  try {
    const result = editing.value === 'new'
      ? await api.createFeeRule(input)
      : await api.editFeeRule(editing.value as number, input)
    if (result.valid) {
      editing.value = null
      await reload()
    } else {
      showBackendErrors(result)
    }
  } catch {
    errorDialog()
  } finally {
    saving.value = false
  }
}

async function remove(rule: FeeRule): Promise<void> {
  const yes = await confirmDialog(
    `Soll die Regel <b>${typeText(rule.type)} ${rangeText(rule)}: ${feeText(rule)}</b> gelöscht werden?`)
  if (!yes) {
    return
  }
  try {
    await api.deleteFeeRule(rule.id)
    if (editing.value === rule.id) {
      editing.value = null
    }
    await reload()
  } catch {
    errorDialog()
  }
}

async function calculateTestPrice(): Promise<void> {
  const price = euroToCent(testPrice.value)
  if (Number.isNaN(price) || price > 100000) {
    testResult.value = null
    return
  }
  try {
    testResult.value = (await api.feePreview([price]))[0]
  } catch {
    errorDialog()
  }
}

function appliedRulesText(preview: FeePreview): string {
  return preview.rules.length === 0
    ? 'keine Regel'
    : preview.rules.map((id) => `Regel ${ruleNumbers.value.get(id)}`).join(' + ')
}
</script>

<template>
  <h1 class="mb-3">Gebühren</h1>

  <p class="text-body-secondary">
    Die Gebühren eines Spiels hängen von seinem Verkaufspreis ab. Die <b>Einstellgebühr</b> fällt für jedes bei der Abgabe
    angenommene Spiel an (verkaufte Spiele gelten als angenommen), die <b>Verkaufsgebühr</b> nur für verkaufte Spiele. Je Gebührenart werden <b>alle</b> Regeln angewendet,
    in deren Preisbereich der Verkaufspreis liegt, und ihre Gebühren addiert (feste Gebühr + Prozent vom
    Verkaufspreis, auf ganze Cent gerundet). Ein Preisbereich gilt für Preise <b>über</b> dem Von-Betrag
    <b>bis einschließlich</b> dem Bis-Betrag; ohne Bis-Betrag gibt es keine Obergrenze.
  </p>

  <form @submit.prevent="save">
    <table class="table align-middle fee-rules">
      <thead>
        <tr>
          <th class="text-end">#</th>
          <th>Art</th>
          <th>Verkaufspreis von (über)</th>
          <th>bis (einschließlich)</th>
          <th>Fester Wert</th>
          <th>Prozent</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <template v-for="row in rows" :key="row.key">
          <tr v-if="row.rule && editing !== row.rule.id">
            <td class="text-end text-body-secondary">{{ row.number }}</td>
            <td>
              <span class="badge" :class="row.rule.type === 'sale' ? 'text-bg-success' : 'text-bg-primary'">
                {{ typeText(row.rule.type) }}
              </span>
            </td>
            <td>{{ formatPrice(row.rule.price_from) }}</td>
            <td>{{ row.rule.price_to === null ? 'ohne Obergrenze' : formatPrice(row.rule.price_to) }}</td>
            <td>{{ row.rule.fixed_fee > 0 ? formatPrice(row.rule.fixed_fee) : '–' }}</td>
            <td>{{ row.rule.percent_fee > 0 ? `${percentText(row.rule.percent_fee)} %` : '–' }}</td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary me-2" :disabled="editing !== null"
                      @click="startEdit(row.rule)">bearbeiten</button>
              <button type="button" class="btn btn-sm btn-outline-danger" :disabled="editing !== null"
                      @click="remove(row.rule)">löschen</button>
            </td>
          </tr>
          <!-- form: in place of the edited rule, or as last row for a new rule -->
          <template v-else>
            <tr class="table-light">
              <td class="text-end text-body-secondary">{{ row.rule ? row.number : 'neu' }}</td>
              <td>
                <select v-model="form.type" class="form-select form-select-sm" aria-label="Art">
                  <option v-for="feeType in feeTypes" :key="feeType.type" :value="feeType.type">
                    {{ feeType.text }}
                  </option>
                </select>
              </td>
              <td>
                <div class="input-group input-group-sm has-validation">
                  <input v-model="form.from" type="text" inputmode="decimal" class="form-control"
                         :class="{ 'is-invalid': errors.from }" aria-label="Verkaufspreis von" :title="priceStepTitle"
                         @keydown.up.prevent="form.from = stepEuroText(form.from, 1)"
                         @keydown.down.prevent="form.from = stepEuroText(form.from, -1)">
                  <span class="input-group-text">€</span>
                  <div class="invalid-feedback">{{ errors.from }}</div>
                </div>
              </td>
              <td>
                <div class="input-group input-group-sm has-validation">
                  <input v-model="form.to" type="text" inputmode="decimal" class="form-control"
                         placeholder="ohne Obergrenze" :class="{ 'is-invalid': errors.to }"
                         aria-label="Verkaufspreis bis" :title="priceStepTitle"
                         @keydown.up.prevent="form.to = stepEuroText(form.to, 1)"
                         @keydown.down.prevent="form.to = stepEuroText(form.to, -1)">
                  <span class="input-group-text">€</span>
                  <div class="invalid-feedback">{{ errors.to }}</div>
                </div>
              </td>
              <td>
                <div class="input-group input-group-sm has-validation">
                  <input v-model="form.fixed" type="text" inputmode="decimal" class="form-control"
                         :class="{ 'is-invalid': errors.fixed || errors.fee }" aria-label="Fester Wert">
                  <span class="input-group-text">€</span>
                  <div class="invalid-feedback">{{ errors.fixed }}</div>
                </div>
              </td>
              <td>
                <div class="input-group input-group-sm has-validation">
                  <input v-model="form.percent" type="text" inputmode="decimal" class="form-control"
                         :class="{ 'is-invalid': errors.percent || errors.fee }" aria-label="Prozent">
                  <span class="input-group-text">%</span>
                  <div class="invalid-feedback">{{ errors.percent }}</div>
                </div>
              </td>
              <td class="text-end text-nowrap">
                <button type="submit" class="btn btn-sm btn-primary me-2" :disabled="saving">speichern</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="cancelEdit">abbrechen</button>
              </td>
            </tr>
            <tr v-if="errors.fee" class="table-light">
              <td></td>
              <td colspan="6" class="text-danger small">{{ errors.fee }}</td>
            </tr>
          </template>
        </template>
        <tr v-if="loaded && rules.length === 0 && editing === null">
          <td colspan="7" class="text-body-secondary">
            Es sind noch keine Regeln angelegt: es werden keine Gebühren berechnet.
          </td>
        </tr>
      </tbody>
    </table>
  </form>

  <button v-if="loaded && editing === null" type="button" class="btn btn-primary" @click="startEdit(null)">
    Regel hinzufügen
  </button>

  <h2 class="h4 mt-5 mb-3">Beispielrechnung</h2>

  <div class="row g-4">
    <div class="col-lg-7">
      <table class="table table-sm">
        <thead>
          <tr>
            <th class="text-end">Verkaufspreis</th>
            <th class="text-end">Einstellgebühr</th>
            <th class="text-end">Verkaufsgebühr</th>
            <th class="ps-4">angewendet</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="example in examples" :key="example.price">
            <td class="text-end">{{ formatPrice(example.price) }}</td>
            <td class="text-end">{{ formatPrice(example.listing_fee) }}</td>
            <td class="text-end">{{ formatPrice(example.sale_fee) }}</td>
            <td class="ps-4 text-body-secondary">{{ appliedRulesText(example) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="col-lg-5">
      <form @submit.prevent="calculateTestPrice">
        <label for="test-price" class="form-label">Gebühr für einen Verkaufspreis berechnen</label>
        <div class="input-group">
          <input id="test-price" v-model="testPrice" type="text" inputmode="decimal" class="form-control"
                 placeholder="z. B. 12,50" :title="priceStepTitle"
                 @keydown.up.prevent="testPrice = stepEuroText(testPrice, 1)"
                 @keydown.down.prevent="testPrice = stepEuroText(testPrice, -1)">
          <span class="input-group-text">€</span>
          <button type="submit" class="btn btn-outline-primary">berechnen</button>
        </div>
      </form>
      <div v-if="testResult" class="mt-3">
        <p class="mb-1">Gebühren für {{ formatPrice(testResult.price) }}:</p>
        <ul class="mb-1">
          <li>Einstellgebühr: <b>{{ formatPrice(testResult.listing_fee) }}</b></li>
          <li>Verkaufsgebühr: <b>{{ formatPrice(testResult.sale_fee) }}</b> (nur wenn verkauft)</li>
        </ul>
        <p class="text-body-secondary small">{{ appliedRulesText(testResult) }}</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fee-rules .input-group {
  min-width: 8rem;
}

.fee-rules .form-select {
  min-width: 9.5rem;
}
</style>
