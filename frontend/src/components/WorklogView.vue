<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { Clock, TrendingUp, Calendar, ChevronDown, ChevronRight, Download, User, RefreshCw } from 'lucide-vue-next'

const props = defineProps({
  currentUser: Object,
  users: Array,
  apiBase: String
})

const isAdmin = computed(() => props.currentUser?.role === 'admin')

// ─── Data ─────────────────────────────────────────────────────────────────────
const workLog = ref([])
const loading = ref(false)
const selectedUserId = ref('')
const groupBy = ref('date') // 'date' | 'project'
const expandedGroups = ref([])

// ─── Fetch ────────────────────────────────────────────────────────────────────

const fetchWorkLog = async () => {
  loading.value = true
  try {
    const uid = (isAdmin.value && selectedUserId.value)
      ? selectedUserId.value
      : props.currentUser?.id
    const url = isAdmin.value
      ? `${props.apiBase}?action=get_all_work_log`
      : `${props.apiBase}?action=get_work_log&user_id=${uid}`
    const res = await fetch(url, {
      headers: { 'X-User-Id': props.currentUser?.id || '' }
    })
    const data = await res.json()
    let entries = data.work_log || []
    // Filter by selected user if admin
    if (isAdmin.value && selectedUserId.value) {
      entries = entries.filter(e => e.user_id === selectedUserId.value)
    }
    workLog.value = entries.sort((a, b) =>
      new Date(b.created_at || b.date) - new Date(a.created_at || a.date)
    )
  } catch (e) { console.error(e) }
  loading.value = false
}

onMounted(fetchWorkLog)
watch(() => props.currentUser?.id, fetchWorkLog)
watch(selectedUserId, fetchWorkLog)

// ─── Helpers ──────────────────────────────────────────────────────────────────

const formatHours = (h) => {
  const total = Math.round(Number(h || 0) * 60)
  const hr = Math.floor(total / 60)
  const mn = total % 60
  if (hr > 0 && mn > 0) return `${hr}h ${mn}m`
  if (hr > 0) return `${hr}h`
  return `${mn}m`
}

const formatDate = (d) => {
  if (!d) return '—'
  return new Date(d + 'T00:00:00').toLocaleDateString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' })
}

const formatDateTime = (dt) => {
  if (!dt) return '—'
  return new Date(dt).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
}

const getUserName = (id) => {
  const u = props.users?.find(u => u.id === id)
  return u ? u.name : id
}

const getUserInitials = (id) => {
  const name = getUserName(id)
  return name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)
}

// ─── Computed totals ──────────────────────────────────────────────────────────

const totalHours = computed(() => workLog.value.reduce((s, e) => s + Number(e.hours || 0), 0))

const today = new Date().toISOString().split('T')[0]
const todayHours = computed(() =>
  workLog.value.filter(e => e.date === today).reduce((s, e) => s + Number(e.hours || 0), 0)
)

const thisWeekHours = computed(() => {
  const now = new Date()
  const monday = new Date(now)
  monday.setDate(now.getDate() - ((now.getDay() + 6) % 7))
  monday.setHours(0, 0, 0, 0)
  return workLog.value
    .filter(e => new Date(e.date + 'T00:00:00') >= monday)
    .reduce((s, e) => s + Number(e.hours || 0), 0)
})

const thisMonthHours = computed(() => {
  const now = new Date()
  const ym = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
  return workLog.value
    .filter(e => (e.date || '').startsWith(ym))
    .reduce((s, e) => s + Number(e.hours || 0), 0)
})

// ─── Grouped entries ─────────────────────────────────────────────────────────

const grouped = computed(() => {
  const map = {}
  workLog.value.forEach(e => {
    const key = groupBy.value === 'date' ? (e.date || '—') : (e.project || '—')
    if (!map[key]) map[key] = { key, entries: [], total: 0 }
    map[key].entries.push(e)
    map[key].total += Number(e.hours || 0)
  })
  return Object.values(map).sort((a, b) => {
    if (groupBy.value === 'date') return b.key.localeCompare(a.key)
    return b.total - a.total
  })
})

const toggleGroup = (key) => {
  const idx = expandedGroups.value.indexOf(key)
  if (idx >= 0) expandedGroups.value.splice(idx, 1)
  else expandedGroups.value.push(key)
}
const isExpanded = (key) => expandedGroups.value.includes(key)

// Expand all by default when data loads
watch(grouped, (g) => {
  if (expandedGroups.value.length === 0 && g.length > 0) {
    expandedGroups.value = g.slice(0, 7).map(g => g.key)
  }
}, { immediate: true })

// ─── CSV Export ───────────────────────────────────────────────────────────────
const exportCsv = () => {
  const uid = (isAdmin.value && selectedUserId.value) ? selectedUserId.value : props.currentUser?.id
  const role = props.currentUser?.role
  const url = role === 'admin'
    ? `${props.apiBase}?action=export_work_logs&format=csv`
    : `${props.apiBase}?action=export_work_logs&user_id=${uid}&format=csv`
  window.open(url, '_blank')
}
</script>

<template>
  <div class="flex-grow overflow-y-auto bg-gray-50 dark:bg-dark-bg p-6">
    <div class="max-w-5xl mx-auto space-y-6">

      <!-- ─── Header ────────────────────────────────────────────────────────── -->
      <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
          <h1 class="text-xl font-extrabold text-gray-900 dark:text-white">Zeiterfassung</h1>
          <p class="text-xs text-gray-500 mt-0.5">Erfasste Arbeitsstunden im Überblick</p>
        </div>
        <div class="flex items-center gap-2">
          <!-- User filter (admin only) -->
          <select v-if="isAdmin"
                  v-model="selectedUserId"
                  class="border border-gray-200 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs font-semibold focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
            <option value="">Alle Mitarbeiter</option>
            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
          </select>
          <!-- Group by -->
          <select v-model="groupBy"
                  class="border border-gray-200 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs font-semibold focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
            <option value="date">Nach Datum</option>
            <option value="project">Nach Projekt</option>
          </select>
          <!-- Refresh -->
          <button type="button" @click="fetchWorkLog"
                  class="flex items-center gap-1.5 px-3 py-1.5 bg-white dark:bg-black border border-gray-200 dark:border-teal-950 text-gray-600 dark:text-gray-400 rounded-lg text-xs font-semibold cursor-pointer hover:border-brand dark:hover:border-dark-brand transition-colors">
            <RefreshCw class="h-3 w-3" />
          </button>
          <!-- Export CSV -->
          <button type="button" @click="exportCsv"
                  class="flex items-center gap-1.5 px-3 py-1.5 bg-brand dark:bg-dark-brand text-white dark:text-black rounded-lg text-xs font-bold cursor-pointer hover:opacity-90 transition-opacity select-none">
            <Download class="h-3 w-3" /> CSV Export
          </button>
        </div>
      </div>

      <!-- ─── Stats Cards ────────────────────────────────────────────────────── -->
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white dark:bg-dark-surface rounded-xl border border-gray-150 dark:border-teal-950/60 p-4">
          <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none mb-1">Heute</p>
          <p class="text-2xl font-extrabold text-gray-900 dark:text-white tabular-nums leading-none">{{ formatHours(todayHours) }}</p>
          <p class="text-[10px] text-gray-400 mt-1">{{ new Date().toLocaleDateString('de-DE', {weekday:'long'}) }}</p>
        </div>
        <div class="bg-white dark:bg-dark-surface rounded-xl border border-gray-150 dark:border-teal-950/60 p-4">
          <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none mb-1">Diese Woche</p>
          <p class="text-2xl font-extrabold text-gray-900 dark:text-white tabular-nums leading-none">{{ formatHours(thisWeekHours) }}</p>
          <p class="text-[10px] text-gray-400 mt-1">Mo–So</p>
        </div>
        <div class="bg-white dark:bg-dark-surface rounded-xl border border-gray-150 dark:border-teal-950/60 p-4">
          <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none mb-1">Diesen Monat</p>
          <p class="text-2xl font-extrabold text-gray-900 dark:text-white tabular-nums leading-none">{{ formatHours(thisMonthHours) }}</p>
          <p class="text-[10px] text-gray-400 mt-1">{{ new Date().toLocaleDateString('de-DE', {month:'long', year:'numeric'}) }}</p>
        </div>
        <div class="bg-white dark:bg-dark-surface rounded-xl border border-gray-150 dark:border-teal-950/60 p-4">
          <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none mb-1">Gesamt</p>
          <p class="text-2xl font-extrabold text-brand dark:text-dark-brand tabular-nums leading-none">{{ formatHours(totalHours) }}</p>
          <p class="text-[10px] text-gray-400 mt-1">{{ workLog.length }} Einträge</p>
        </div>
      </div>

      <!-- ─── Loading ───────────────────────────────────────────────────────── -->
      <div v-if="loading" class="flex items-center justify-center py-16 text-gray-400 text-sm">
        <RefreshCw class="h-4 w-4 animate-spin mr-2" /> Lade Daten…
      </div>

      <!-- ─── Empty state ───────────────────────────────────────────────────── -->
      <div v-else-if="!workLog.length" class="text-center py-16 text-gray-400">
        <Clock class="h-10 w-10 mx-auto mb-3 opacity-30" />
        <p class="font-semibold text-sm">Keine Zeiteinträge gefunden.</p>
        <p class="text-xs mt-1">Starten Sie einen Timer oder buchen Sie Stunden in einer Aufgabe.</p>
      </div>

      <!-- ─── Grouped entries ────────────────────────────────────────────────── -->
      <div v-else class="space-y-2">
        <div v-for="group in grouped" :key="group.key"
             class="bg-white dark:bg-dark-surface rounded-xl border border-gray-150 dark:border-teal-950/60 overflow-hidden">

          <!-- Group header (clickable) -->
          <button type="button" @click="toggleGroup(group.key)"
                  class="w-full flex items-center justify-between px-4 py-3 hover:bg-gray-50 dark:hover:bg-black/20 transition-colors cursor-pointer">
            <div class="flex items-center gap-3">
              <ChevronRight class="h-4 w-4 text-gray-400 transition-transform duration-150 flex-shrink-0"
                            :class="isExpanded(group.key) ? 'rotate-90' : ''" />
              <div class="text-left">
                <p class="text-sm font-bold text-gray-900 dark:text-white">
                  {{ groupBy === 'date' ? formatDate(group.key) : group.key }}
                </p>
                <p class="text-[10px] text-gray-400">{{ group.entries.length }} {{ group.entries.length === 1 ? 'Eintrag' : 'Einträge' }}</p>
              </div>
            </div>
            <span class="text-base font-extrabold tabular-nums"
                  :class="group.total >= 8 ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-700 dark:text-gray-300'">
              {{ formatHours(group.total) }}
            </span>
          </button>

          <!-- Entries table -->
          <div v-if="isExpanded(group.key)" class="border-t border-gray-100 dark:border-teal-950/40">
            <div v-for="(entry, ei) in group.entries" :key="entry.id"
                 class="flex items-start gap-3 px-4 py-2.5 text-xs"
                 :class="ei > 0 ? 'border-t border-gray-50 dark:border-teal-950/20' : ''">

              <!-- User avatar -->
              <div class="flex-shrink-0 w-6 h-6 rounded-full bg-brand/15 dark:bg-dark-brand/20 flex items-center justify-center text-[10px] font-bold text-brand dark:text-dark-brand select-none mt-0.5">
                {{ getUserInitials(entry.user_id) }}
              </div>

              <!-- Main content -->
              <div class="flex-grow min-w-0 space-y-0.5">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="font-semibold text-gray-800 dark:text-gray-200">{{ getUserName(entry.user_id) }}</span>
                  <span class="text-gray-400">·</span>
                  <!-- Project (when grouped by date) -->
                  <span v-if="groupBy === 'date'" class="px-1.5 py-0.5 bg-gray-100 dark:bg-black/50 text-gray-500 dark:text-gray-400 rounded text-[10px] font-semibold">
                    📁 {{ entry.project }}
                  </span>
                  <!-- Date (when grouped by project) -->
                  <span v-else class="text-gray-400 text-[10px]">{{ formatDate(entry.date) }}</span>
                  <span class="text-gray-400 text-[10px]">{{ formatDateTime(entry.created_at) }}</span>
                </div>
                <!-- Task + Description -->
                <div class="flex items-start gap-2 flex-wrap">
                  <span class="text-[10px] text-gray-400 font-mono">{{ entry.task_id }}</span>
                  <span v-if="entry.description" class="text-[11px] text-gray-600 dark:text-gray-400 italic">
                    „{{ entry.description }}"
                  </span>
                </div>
              </div>

              <!-- Hours badge -->
              <div class="flex-shrink-0 px-2.5 py-1 rounded-lg text-xs font-extrabold tabular-nums"
                   :class="Number(entry.hours) >= 4 ? 'bg-brand/10 text-brand dark:text-dark-brand' : 'bg-gray-100 dark:bg-black/50 text-gray-700 dark:text-gray-300'">
                {{ formatHours(entry.hours) }}
              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</template>
