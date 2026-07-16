<script setup>
import { ref, watch, computed, onUnmounted } from 'vue'
import { Trash2, Play, Square, Clock, Archive, Edit3, Eye, Plus, ChevronRight, MessageSquare } from 'lucide-vue-next'

const props = defineProps({
  show: Boolean,
  isEditing: Boolean,
  taskForm: Object,
  projects: Array,
  users: Array,
  teams: Array,
  isViewer: Boolean,
  apiBase: String,
  currentUser: Object
})

const emit = defineEmits(['close', 'save', 'delete', 'commentAdded', 'archive'])

const isAdmin = computed(() => props.currentUser?.role === 'admin')

// ─── Mode ─────────────────────────────────────────────────────────────────────
const mode = ref('do')

// ─── Multi-Assignee ───────────────────────────────────────────────────────────
const isMultiAssign = ref(false)
const selectedUserIds = ref([])
const selectedTeamIds = ref([])

// ─── Collapsible L2 subtasks ─────────────────────────────────────────────────
const expandedSubIds = ref([])
const toggleSubExpand = (id) => {
  const idx = expandedSubIds.value.indexOf(id)
  if (idx >= 0) expandedSubIds.value.splice(idx, 1)
  else expandedSubIds.value.push(id)
}
const isSubExpanded = (id) => expandedSubIds.value.includes(id)

// ─── Time inputs ──────────────────────────────────────────────────────────────
const manualH = ref(0)
const manualM = ref(0)
const workDescription = ref('')
const plannedH = ref(0)
const plannedM = ref(0)
const spentH = ref(0)
const spentM = ref(0)

// ─── Timer ────────────────────────────────────────────────────────────────────
const timerInterval = ref(null)
const liveSessionSeconds = ref(0)

// ─── Comments ─────────────────────────────────────────────────────────────────
const taskComments = ref([])
const newTaskCommentText = ref('')
const selectedCommentUser = ref('')

// ─── Task work log ────────────────────────────────────────────────────────────
const taskWorkLog = ref([])
const showWorkLog = ref(false)

const editingWorkLog = ref(null) // holds entry during edit
const editLogH = ref(0)
const editLogM = ref(0)
const editLogDesc = ref('')

const startEditWorkLog = (entry) => {
  editingWorkLog.value = entry
  const hm = decimalToHM(entry.hours)
  editLogH.value = hm.h
  editLogM.value = hm.m
  editLogDesc.value = entry.description || ''
}

const executeEditWorkLog = async () => {
  if (!editingWorkLog.value) return
  if (!editLogDesc.value.trim()) {
    alert('Bitte tragen Sie eine Tätigkeit ein.')
    return
  }
  const totalHours = hmToDecimal(editLogH.value, editLogM.value)
  try {
    const res = await fetch(`${props.apiBase}?action=edit_work_log`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        id: editingWorkLog.value.id,
        hours: totalHours,
        description: editLogDesc.value.trim()
      })
    })
    if (res.ok) {
      editingWorkLog.value = null
      // Reload task data to sync spent_hours in UI
      emit('commentAdded') // triggers loadAllData in parent
      // Wait a brief moment, then refresh logs
      setTimeout(async () => {
        // Read fresh spent_hours
        const hm = decimalToHM(props.taskForm.spent_hours)
        spentH.value = hm.h
        spentM.value = hm.m
        await loadTaskWorkLog()
      }, 300)
    } else {
      const err = await res.json()
      alert('Fehler: ' + err.error)
    }
  } catch (e) {
    console.error(e)
  }
}

// ─── Quick subtask ────────────────────────────────────────────────────────────
const quickSubtaskTitle = ref('')

// ─── Helpers ──────────────────────────────────────────────────────────────────

const decimalToHM = (decimal) => {
  const total = Math.round(Number(decimal || 0) * 60)
  return { h: Math.floor(total / 60), m: total % 60 }
}

const hmToDecimal = (h, m) =>
  Number(((Number(h) || 0) + (Number(m) || 0) / 60).toFixed(4))

const formatHours = (decimal) => {
  const total = Math.round(Number(decimal || 0) * 60)
  const h = Math.floor(total / 60)
  const m = total % 60
  if (h > 0 && m > 0) return `${h}h ${m}m`
  if (h > 0) return `${h}h`
  return `${m}m`
}

const formatTime = (seconds) => {
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  return `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`
}

const getUserName = (id) => props.users?.find(u => u.id === id)?.name || id

// ─── Computed ─────────────────────────────────────────────────────────────────

const isAssigned = computed(() => {
  if (!props.currentUser || !props.taskForm) return false
  const assignedUsers = []
  const usersStr = props.taskForm.assignee_users || ''
  if (usersStr) assignedUsers.push(...usersStr.split(',').filter(Boolean))
  if (props.taskForm.assignee_user) assignedUsers.push(props.taskForm.assignee_user)
  if (assignedUsers.includes(props.currentUser.id)) return true
  const teamsStr = props.taskForm.assignee_teams || ''
  const assignedTeams = []
  if (teamsStr) assignedTeams.push(...teamsStr.split(',').filter(Boolean))
  if (props.taskForm.assignee_team) assignedTeams.push(props.taskForm.assignee_team)
  if (assignedUsers.length === 0 && assignedTeams.length === 0) return false
  const myTeamIds = props.teams
    ? props.teams.filter(t => t.members?.includes(props.currentUser.id)).map(t => t.id)
    : []
  return myTeamIds.some(id => assignedTeams.includes(id))
})

const liveTotalSpentHours = computed(() =>
  Number(props.taskForm?.spent_hours || 0) + liveSessionSeconds.value / 3600
)

const subtaskProgress = computed(() => {
  const subs = props.taskForm?.subtasks || []
  if (!subs.length) return null
  let total = 0, done = 0
  subs.forEach(s => {
    total++; if (s.done) done++
    ;(s.subtasks || []).forEach(s2 => { total++; if (s2.done) done++ })
  })
  return { total, done, pct: total > 0 ? Math.round((done / total) * 100) : 0 }
})

const assigneeNames = computed(() => {
  if (!props.taskForm) return ''
  const names = []
  const usersStr = props.taskForm.assignee_users || props.taskForm.assignee_user || ''
  usersStr.split(',').filter(Boolean).forEach(uid => {
    const u = props.users?.find(u => u.id === uid)
    if (u) names.push(u.name)
  })
  const teamsStr = props.taskForm.assignee_teams || props.taskForm.assignee_team || ''
  teamsStr.split(',').filter(Boolean).forEach(tid => {
    const t = props.teams?.find(t => t.id === tid)
    if (t) names.push(`👥 ${t.name}`)
  })
  return names.join(', ')
})

const manualMinutesTotal = computed(() =>
  (Number(manualH.value) || 0) * 60 + (Number(manualM.value) || 0)
)

const pctUsed = computed(() => {
  if (!props.taskForm?.planned_hours || props.taskForm.planned_hours <= 0) return null
  return Math.min(100, (liveTotalSpentHours.value / props.taskForm.planned_hours) * 100)
})

const isOverBudget = computed(() =>
  props.taskForm?.planned_hours > 0 && liveTotalSpentHours.value > props.taskForm.planned_hours
)

// ─── Timer & Loading logs ─────────────────────────────────────────────────────

const loadTaskWorkLog = async () => {
  if (!props.isEditing || !props.taskForm?.id || !props.apiBase) { taskWorkLog.value = []; return }
  try {
    const res = await fetch(
      `${props.apiBase}?action=get_task_work_log&task_id=${encodeURIComponent(props.taskForm.id)}`,
      { headers: { 'X-User-Id': props.currentUser?.id || '' } }
    )
    const data = await res.json()
    taskWorkLog.value = (data.work_log || []).sort(
      (a, b) => new Date(b.created_at || b.date) - new Date(a.created_at || a.date)
    )
  } catch (e) { console.error(e) }
}

const startTicking = () => {
  if (timerInterval.value) clearInterval(timerInterval.value)
  if (!props.taskForm?.timer_start) { liveSessionSeconds.value = 0; return }
  const start = new Date(props.taskForm.timer_start).getTime()
  const tick = () => { liveSessionSeconds.value = Math.max(0, Math.floor((Date.now() - start) / 1000)) }
  tick()
  timerInterval.value = setInterval(tick, 1000)
}

const stopTicking = () => {
  if (timerInterval.value) { clearInterval(timerInterval.value); timerInterval.value = null }
  liveSessionSeconds.value = 0
}

const saveTaskSilent = async (extraFields = {}) => {
  try {
    const res = await fetch(`${props.apiBase}?action=save_task`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-User-Id': props.currentUser?.id || '' },
      body: JSON.stringify({ ...props.taskForm, user_id: props.currentUser?.id, ...extraFields })
    })
    if (res.ok) emit('commentAdded')
  } catch (e) { console.error(e) }
}

const toggleTimer = async () => {
  if (props.isViewer || !props.taskForm?.id) return
  if (props.taskForm.timer_start) {
    const desc = workDescription.value.trim()
    if (!desc) {
      alert('Bitte tragen Sie eine Tätigkeit ein, bevor Sie den Timer stoppen.')
      return
    }
    const elapsed = Math.max(0, Math.floor((Date.now() - new Date(props.taskForm.timer_start).getTime()) / 1000))
    props.taskForm.spent_hours = Number((Number(props.taskForm.spent_hours || 0) + elapsed / 3600).toFixed(4))
    props.taskForm.timer_start = ''
    await saveTaskSilent({ work_log_description: desc })
    workDescription.value = ''
    await loadTaskWorkLog()
  } else {
    props.taskForm.timer_start = new Date().toISOString()
    await saveTaskSilent()
  }
}

// ─── Manual booking ───────────────────────────────────────────────────────────

const addManualHours = async () => {
  const totalMins = manualMinutesTotal.value
  if (totalMins <= 0) return
  const desc = workDescription.value.trim()
  if (!desc) {
    alert('Bitte tragen Sie eine Tätigkeit ein.')
    return
  }
  props.taskForm.spent_hours = Number((Number(props.taskForm.spent_hours || 0) + totalMins / 60).toFixed(4))
  const hm = decimalToHM(props.taskForm.spent_hours)
  spentH.value = hm.h; spentM.value = hm.m
  await saveTaskSilent({ work_log_description: desc })
  manualH.value = 0; manualM.value = 0; workDescription.value = ''
  await loadTaskWorkLog()
}

// ─── Quick subtask ────────────────────────────────────────────────────────────

const addQuickSubtask = () => {
  if (!quickSubtaskTitle.value.trim()) return
  if (!props.taskForm.subtasks) props.taskForm.subtasks = []
  props.taskForm.subtasks.push({
    id: 'sub1_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
    title: quickSubtaskTitle.value.trim(), done: false, subtasks: []
  })
  quickSubtaskTitle.value = ''
}

// ─── Edit-mode subtasks ───────────────────────────────────────────────────────

const addSubtaskLevel1 = () => {
  if (!props.taskForm.subtasks) props.taskForm.subtasks = []
  props.taskForm.subtasks.push({
    id: 'sub1_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
    title: '', done: false, subtasks: []
  })
}

const addSubtaskLevel2 = (parent) => {
  if (!parent.subtasks) parent.subtasks = []
  parent.subtasks.push({
    id: 'sub2_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
    title: '', done: false
  })
}

const removeSubtaskLevel1 = (idx) => props.taskForm.subtasks.splice(idx, 1)
const removeSubtaskLevel2 = (parent, idx) => parent.subtasks.splice(idx, 1)

// ─── Edit-mode H+M sync ───────────────────────────────────────────────────────

const syncPlannedToForm = () => { props.taskForm.planned_hours = hmToDecimal(plannedH.value, plannedM.value) }
const syncSpentToForm   = () => { props.taskForm.spent_hours   = hmToDecimal(spentH.value, spentM.value) }

// ─── Comments ─────────────────────────────────────────────────────────────────

const loadTaskComments = async () => {
  if (!props.isEditing || !props.taskForm?.id || !props.apiBase) { taskComments.value = []; return }
  try {
    const res = await fetch(`${props.apiBase}?action=get_task_comments&project=${encodeURIComponent(props.taskForm.project)}&task_id=${encodeURIComponent(props.taskForm.id)}`)
    const data = await res.json()
    if (data.comments) taskComments.value = data.comments
  } catch (e) { console.error(e) }
}

const postTaskComment = async () => {
  if (!newTaskCommentText.value.trim() || !props.taskForm?.id || !props.currentUser) return
  try {
    const res = await fetch(`${props.apiBase}?action=add_task_comment`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-User-Id': props.currentUser?.id || '' },
      body: JSON.stringify({
        project: props.taskForm.project, task_id: props.taskForm.id,
        task_title: props.taskForm.title, author_id: props.currentUser.id,
        text: newTaskCommentText.value
      })
    })
    if (res.ok) { newTaskCommentText.value = ''; await loadTaskComments(); emit('commentAdded') }
  } catch (e) { console.error(e) }
}

const addMention = (uid) => { newTaskCommentText.value += ` @${uid} ` }

// ─── Markdown ─────────────────────────────────────────────────────────────────

const renderMarkdown = (text) => {
  if (!text) return ''
  let html = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
  html = html.replace(/^\s*[-*]\s+(.*)$/gm, '<li class="ml-4 list-disc">$1</li>')
  return html.split('\n').join('<br>')
}

// ─── Save ─────────────────────────────────────────────────────────────────────

const handleSave = () => {
  if (isMultiAssign.value) {
    props.taskForm.assignee_users = selectedUserIds.value.join(',')
    props.taskForm.assignee_teams = selectedTeamIds.value.join(',')
    props.taskForm.assignee_user = selectedUserIds.value[0] || ''
    props.taskForm.assignee_team = selectedTeamIds.value[0] || ''
  } else {
    props.taskForm.assignee_users = props.taskForm.assignee_user || ''
    props.taskForm.assignee_teams = props.taskForm.assignee_team || ''
  }
  emit('save')
}

// ─── Watchers ─────────────────────────────────────────────────────────────────

watch(() => props.taskForm?.timer_start, v => v ? startTicking() : stopTicking(), { immediate: true })

watch(() => props.show, (newShow) => {
  if (newShow) {
    mode.value = props.isEditing ? 'do' : 'edit'
    expandedSubIds.value = []
    loadTaskComments()
    loadTaskWorkLog()
    if (props.taskForm?.timer_start) startTicking()

    const usersStr = props.taskForm?.assignee_users || ''
    const teamsStr = props.taskForm?.assignee_teams || ''
    selectedUserIds.value = usersStr ? usersStr.split(',').filter(Boolean) : []
    selectedTeamIds.value = teamsStr ? teamsStr.split(',').filter(Boolean) : []
    if (selectedUserIds.value.length > 1 || selectedTeamIds.value.length > 1 ||
        (selectedUserIds.value.length > 0 && selectedTeamIds.value.length > 0)) {
      isMultiAssign.value = true
    } else {
      isMultiAssign.value = false
      if (props.taskForm?.assignee_user && !selectedUserIds.value.length) selectedUserIds.value = [props.taskForm.assignee_user]
      if (props.taskForm?.assignee_team && !selectedTeamIds.value.length) selectedTeamIds.value = [props.taskForm.assignee_team]
    }

    const ph = decimalToHM(props.taskForm?.planned_hours)
    plannedH.value = ph.h; plannedM.value = ph.m
    const sh = decimalToHM(props.taskForm?.spent_hours)
    spentH.value = sh.h; spentM.value = sh.m

    manualH.value = 0; manualM.value = 0
    workDescription.value = ''; quickSubtaskTitle.value = ''
    showWorkLog.value = false
  } else {
    taskComments.value = []
    taskWorkLog.value = []
    showWorkLog.value = false
    newTaskCommentText.value = ''
    stopTicking()
  }
})

watch(() => props.taskForm?.id, () => {
  loadTaskComments()
  loadTaskWorkLog()
})

onUnmounted(() => stopTicking())
</script>

<template>
  <div v-if="show" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 overflow-y-auto">
    <div class="bg-white dark:bg-dark-surface rounded-2xl w-full overflow-hidden flex flex-col shadow-2xl"
         :class="mode === 'do' ? 'max-w-5xl max-h-[90vh]' : 'max-w-3xl max-h-[92vh]'"
         style="animation: slideUp 0.2s ease-out;">

      <!-- ═══ HEADER ═══════════════════════════════════════════════════════════ -->
      <header class="flex-shrink-0 px-5 py-2.5 flex items-center justify-between border-b border-gray-200 dark:border-teal-955"
              :class="mode === 'do'
                ? 'bg-gray-50 dark:bg-black/55'
                : 'bg-gradient-to-r from-brand/5 to-white dark:from-dark-brand/10 dark:to-black/40'">
        <div class="flex items-center gap-3 min-w-0">
          <div class="flex-shrink-0 w-6 h-6 rounded-lg flex items-center justify-center"
               :class="mode === 'do' ? 'bg-emerald-500/15' : 'bg-brand/15 dark:bg-dark-brand/20'">
            <Eye v-if="mode === 'do'" class="h-3 w-3 text-emerald-600 dark:text-emerald-400" />
            <Edit3 v-else class="h-3 w-3 text-brand dark:text-dark-brand" />
          </div>
          <div class="min-w-0">
            <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 dark:text-gray-550 select-none leading-none">
              {{ isEditing ? (mode === 'do' ? 'Do-Mode' : 'Edit-Mode') : 'Neue Aufgabe' }}
            </p>
            <h3 class="text-sm font-extrabold text-gray-900 dark:text-white truncate leading-snug">
              {{ isEditing ? (taskForm.title || 'Aufgabe') : 'Neue Aufgabe erstellen' }}
            </h3>
          </div>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
          <template v-if="isEditing">
            <button type="button" @click="mode = mode === 'do' ? 'edit' : 'do'"
                    class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-all cursor-pointer select-none"
                    :class="mode === 'do'
                      ? 'bg-brand/10 border-brand/25 text-brand dark:text-dark-brand hover:bg-brand/20'
                      : 'bg-emerald-500/10 border-emerald-500/25 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/20'">
              <Edit3 v-if="mode === 'do'" class="h-3 w-3" />
              <Eye v-else class="h-3 w-3" />
              {{ mode === 'do' ? 'Bearbeiten' : 'Do-Mode' }}
            </button>
          </template>
          <button type="button" @click="emit('close')"
                  class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:text-gray-750 dark:hover:text-gray-200 hover:bg-gray-105 dark:hover:bg-black/50 transition-colors cursor-pointer text-sm">✕</button>
        </div>
      </header>

      <!-- ═══ BODY ═══════════════════════════════════════════════════════════════ -->

      <!-- ══ DO-MODE: two-column layout ══════════════════════════════════════════ -->
      <div v-if="mode === 'do'" class="flex overflow-hidden flex-grow min-h-0">

        <!-- ── LEFT: Task content ─────────────────────────────────────────────── -->
        <div class="flex-1 min-w-0 overflow-y-auto p-5 space-y-4">

          <!-- Not-assigned warning (compact) -->
          <div v-if="isEditing && !isAssigned"
               class="flex items-center gap-2 bg-amber-50 dark:bg-amber-955/30 border border-amber-200 dark:border-amber-800/50 rounded-lg px-3 py-2 text-xs text-amber-850 dark:text-amber-300">
            <span class="select-none text-sm">⚠️</span>
            <span><strong class="font-bold">Hinweis:</strong> Sie / Ihr Team sind dieser Aufgabe nicht zugewiesen.</span>
          </div>

          <!-- Task title + meta -->
          <div class="space-y-2">
            <h2 class="text-xl font-extrabold text-gray-900 dark:text-white leading-tight tracking-tight">{{ taskForm.title || '–' }}</h2>
            <div class="flex flex-wrap gap-1.5 items-center">
              <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 dark:bg-black/50 text-gray-500 dark:text-gray-400 rounded-md text-[11px] font-semibold">
                📁 {{ taskForm.project }}
              </span>
              <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold"
                    :class="{
                      'bg-red-100 dark:bg-red-955/40 text-red-700 dark:text-red-400': taskForm.priority === 'high',
                      'bg-amber-105 dark:bg-amber-955/40 text-amber-700 dark:text-amber-400': taskForm.priority === 'medium',
                      'bg-blue-100 dark:bg-blue-955/40 text-blue-700 dark:text-blue-400': taskForm.priority === 'low'
                    }">
                {{ taskForm.priority === 'high' ? '🔴 Hoch' : taskForm.priority === 'medium' ? '🟡 Mittel' : '🔵 Niedrig' }}
              </span>
              <span v-if="taskForm.due_date" class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 dark:bg-black/50 text-gray-500 dark:text-gray-400 rounded-md text-[11px] font-semibold">
                📅 {{ new Date(taskForm.due_date).toLocaleDateString('de-DE') }}
              </span>
              <span v-if="assigneeNames" class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 dark:bg-black/50 text-gray-500 dark:text-gray-400 rounded-md text-[11px] font-semibold">
                👤 {{ assigneeNames }}
              </span>
            </div>

            <!-- Status selector (inline) -->
            <div class="flex items-center gap-2">
              <span class="text-[10px] text-gray-400 font-bold uppercase tracking-wider select-none">Status:</span>
              <select v-model="taskForm.status" :disabled="isViewer"
                      class="bg-white dark:bg-black border border-gray-200 dark:border-teal-955 rounded-lg px-2 py-0.5 font-bold text-[11px] cursor-pointer focus:outline-none transition-colors"
                      :class="{
                        'text-gray-500': taskForm.status === 'todo',
                        'text-brand dark:text-dark-brand': taskForm.status === 'in-progress',
                        'text-emerald-600 dark:text-emerald-400': taskForm.status === 'done'
                      }">
                <option value="todo">⬜ Zu Tun</option>
                <option value="in-progress">🔄 In Bearbeitung</option>
                <option value="done">✅ Erledigt</option>
              </select>
            </div>
          </div>

          <!-- Description (rendered) -->
          <div v-if="taskForm.body" class="space-y-1">
            <h4 class="text-[10px] font-bold text-gray-400 dark:text-gray-550 uppercase tracking-widest select-none">Beschreibung</h4>
            <div class="bg-gray-50/70 dark:bg-black/20 border border-gray-200 dark:border-teal-955/50 rounded-xl px-4 py-3 text-xs text-gray-700 dark:text-gray-300 leading-relaxed"
                 v-html="renderMarkdown(taskForm.body)"></div>
          </div>

          <!-- ── Subtasks ─────────────────────────────────────────────────────── -->
          <div class="space-y-2">
            <!-- Header -->
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <h4 class="text-[10px] font-bold text-gray-400 dark:text-gray-550 uppercase tracking-widest select-none">Unteraufgaben</h4>
                <span v-if="subtaskProgress" class="text-[10px] font-bold tabular-nums"
                      :class="subtaskProgress.done === subtaskProgress.total ? 'text-emerald-500' : 'text-gray-400'">
                  {{ subtaskProgress.done }}/{{ subtaskProgress.total }}
                </span>
              </div>
              <button v-if="!isViewer" type="button" @click="mode = 'edit'"
                      class="flex items-center gap-1 text-[11px] text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer select-none">
                <Edit3 class="h-3 w-3" /> Verwalten
              </button>
            </div>

            <!-- Progress bar (thin) -->
            <div v-if="subtaskProgress && subtaskProgress.total > 0" class="h-1 bg-gray-200 dark:bg-black rounded-full overflow-hidden">
              <div class="h-full bg-emerald-500 rounded-full transition-all duration-300" :style="{ width: subtaskProgress.pct + '%' }"></div>
            </div>

            <!-- Subtask list -->
            <div v-if="taskForm.subtasks && taskForm.subtasks.length" class="space-y-px">
              <div v-for="sub1 in taskForm.subtasks" :key="sub1.id"
                   class="rounded-lg overflow-hidden hover:bg-gray-50/80 dark:hover:bg-black/20 transition-colors">
                <!-- Level 1 row -->
                <div class="flex items-center gap-2 px-2 py-1.5 group">
                  <input type="checkbox" v-model="sub1.done" :disabled="isViewer"
                         class="rounded text-brand dark:text-dark-brand focus:ring-brand h-4 w-4 flex-shrink-0 cursor-pointer" />
                  <span class="flex-grow text-xs font-semibold text-gray-800 dark:text-gray-200 select-none leading-snug"
                        :class="{ 'line-through text-gray-400 dark:text-gray-555': sub1.done }">
                    {{ sub1.title || 'Ohne Titel' }}
                  </span>
                  <!-- Expand toggle for L2 subtasks -->
                  <button v-if="sub1.subtasks && sub1.subtasks.length" type="button"
                          @click="toggleSubExpand(sub1.id)"
                          class="flex-shrink-0 flex items-center gap-1 text-[10px] text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 cursor-pointer select-none transition-colors">
                    <span class="font-bold tabular-nums">{{ sub1.subtasks.length }}</span>
                    <ChevronRight class="h-3 w-3 transition-transform duration-150"
                                  :class="isSubExpanded(sub1.id) ? 'rotate-90' : ''" />
                  </button>
                </div>
                <!-- Level 2 rows (collapsible) -->
                <div v-if="sub1.subtasks && sub1.subtasks.length && isSubExpanded(sub1.id)"
                     class="px-2 pb-1 pt-0.5 space-y-0">
                  <label v-for="sub2 in sub1.subtasks" :key="sub2.id"
                         class="flex items-center gap-2 pl-6 py-1 cursor-pointer">
                    <input type="checkbox" v-model="sub2.done" :disabled="isViewer"
                           class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5 flex-shrink-0 cursor-pointer" />
                    <span class="text-[11px] text-gray-500 dark:text-gray-500 select-none"
                          :class="{ 'line-through': sub2.done }">{{ sub2.title || 'Ohne Titel' }}</span>
                  </label>
                </div>
              </div>
            </div>

            <div v-else class="text-center py-3 text-xs text-gray-400 bg-gray-50/40 dark:bg-black/10 rounded-lg border border-dashed border-gray-205 dark:border-teal-955/40">
              Keine Unteraufgaben vorhanden.
            </div>

            <!-- Quick-add -->
            <div v-if="!isViewer" class="flex gap-1.5">
              <input type="text" v-model="quickSubtaskTitle" placeholder="Schnell hinzufügen…"
                     @keyup.enter="addQuickSubtask"
                     class="flex-grow border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
              <button type="button" @click="addQuickSubtask"
                      class="flex items-center gap-1 px-2.5 py-1.5 bg-brand dark:bg-dark-brand text-white dark:text-black rounded-lg text-xs font-bold cursor-pointer hover:opacity-90 transition-opacity select-none">
                <Plus class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
        </div>

        <!-- ── RIGHT: Time + Comments ──────────────────────────────────────────── -->
        <div class="w-72 flex-shrink-0 border-l border-gray-200 dark:border-teal-955 flex flex-col overflow-hidden">

          <!-- ─ TIME TRACKING ─────────────────────────────────────────────────── -->
          <div class="flex-shrink-0 p-4 space-y-3 border-b border-gray-200 dark:border-teal-955">

            <!-- Compact stats row -->
            <div class="space-y-1.5">
              <div class="flex items-center justify-between">
                <span class="flex items-center gap-1.5 text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none">
                  <Clock class="h-3 w-3" /> Zeiterfassung
                </span>
                <!-- Live timer badge -->
                <div v-if="taskForm.timer_start" class="flex items-center gap-1.5 text-red-500 text-[11px] font-mono font-bold">
                  <span class="relative flex h-1.5 w-1.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-405 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-red-500"></span>
                  </span>
                  {{ formatTime(liveSessionSeconds) }}
                </div>
              </div>

              <!-- Erfasst / Geplant inline -->
              <div class="flex items-baseline gap-2">
                <span class="text-xl font-extrabold text-gray-900 dark:text-white tabular-nums leading-none">
                  {{ formatHours(liveTotalSpentHours) }}
                </span>
                <span v-if="taskForm.planned_hours > 0" class="text-xs text-gray-400 font-semibold leading-none">
                  von {{ formatHours(taskForm.planned_hours) }}
                </span>
                <span v-else class="text-xs text-gray-400 font-semibold leading-none">erfasst</span>
              </div>

              <!-- Progress bar + % -->
              <div v-if="pctUsed !== null" class="space-y-0.5">
                <div class="h-1.5 bg-gray-200 dark:bg-black rounded-full overflow-hidden">
                  <div class="h-full rounded-full transition-all duration-500"
                       :class="isOverBudget ? 'bg-red-500' : 'bg-brand dark:bg-dark-brand'"
                       :style="{ width: pctUsed + '%' }"></div>
                </div>
                <div class="flex items-center justify-between text-[10px] font-bold"
                     :class="isOverBudget ? 'text-red-505' : 'text-gray-405'">
                  <span>{{ Math.round(pctUsed) }}%</span>
                  <span v-if="isOverBudget">+{{ formatHours(liveTotalSpentHours - taskForm.planned_hours) }} über Budget</span>
                </div>
              </div>
            </div>

            <!-- Timer button -->
            <button v-if="!isViewer" type="button" @click="toggleTimer" :disabled="!taskForm.id"
                    class="w-full flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer border-0"
                    :class="taskForm.timer_start
                      ? 'bg-red-500 hover:bg-red-600 text-white select-none'
                      : 'bg-brand dark:bg-dark-brand hover:opacity-90 text-white dark:text-black select-none'">
              <Play v-if="!taskForm.timer_start" class="h-3.5 w-3.5 fill-current" />
              <Square v-else class="h-3.5 w-3.5 fill-current" />
              {{ taskForm.timer_start ? 'Timer stoppen' : 'Timer starten' }}
            </button>

            <!-- Tätigkeitsbeschreibung -->
            <div v-if="!isViewer" class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none">
                Tätigkeit <span class="text-red-500 font-extrabold">* Pflichtfeld</span>
              </label>
              <textarea v-model="workDescription" rows="2"
                        placeholder="Genaue Tätigkeit beschreiben (erforderlich)…"
                        class="w-full border bg-white dark:bg-black rounded-lg px-2.5 py-1.5 text-xs focus:outline-none resize-none transition-colors"
                        :class="!workDescription.trim() ? 'border-red-400/50 focus:border-red-500 placeholder-red-300 dark:placeholder-red-950/60' : 'border-gray-200 dark:border-teal-955 focus:border-brand dark:focus:border-dark-brand placeholder-gray-300 dark:placeholder-gray-600'"></textarea>
            </div>

            <!-- Manual H+M booking -->
            <div v-if="!isViewer" class="space-y-1.5">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none">Manuell buchen</label>
              <div class="flex items-center gap-1.5">
                <!-- Hours -->
                <input type="number" min="0" max="99" step="1" v-model.number="manualH"
                       @keyup.enter="addManualHours"
                       class="w-14 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-lg px-2 py-1.5 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                <span class="text-[11px] text-gray-400 font-bold select-none">h</span>
                <input type="number" min="0" max="59" step="5" v-model.number="manualM"
                       @keyup.enter="addManualHours"
                       class="w-14 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-lg px-2 py-1.5 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                <span class="text-[11px] text-gray-400 font-bold select-none">m</span>
                <button type="button" @click="addManualHours"
                        :disabled="manualMinutesTotal <= 0 || !workDescription.trim()"
                        class="ml-auto px-3 py-1.5 bg-gray-105 dark:bg-black/50 hover:bg-gray-200 dark:hover:bg-teal-955/60 border border-gray-200 dark:border-teal-955 rounded-lg text-xs font-bold text-gray-700 dark:text-gray-300 transition-colors cursor-pointer select-none disabled:opacity-40 disabled:cursor-not-allowed">
                  Buchen
                </button>
              </div>
              <p v-if="manualMinutesTotal > 0" class="text-[10px] text-brand dark:text-dark-brand font-bold tabular-nums">
                = {{ formatHours(manualMinutesTotal / 60) }}
              </p>
              <p v-if="!taskForm.id" class="text-[10px] text-gray-400 italic">Erst nach dem Erstellen verfügbar.</p>
            </div>
          </div>

          <!-- ─ WORK LOG ────────────────────────────────────────────────────── -->
          <div v-if="isEditing" class="flex-shrink-0 border-b border-gray-100 dark:border-teal-950/60">
            <button type="button" @click="showWorkLog = !showWorkLog; if(showWorkLog && !taskWorkLog.length) loadTaskWorkLog()"
                    class="w-full flex items-center justify-between px-4 py-2.5 hover:bg-gray-50/50 dark:hover:bg-black/10 transition-colors cursor-pointer">
              <div class="flex items-center gap-2">
                <Clock class="h-3 w-3 text-gray-400" />
                <span class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none">Zeitprotokoll</span>
                <span v-if="taskWorkLog.length" class="text-[10px] font-bold text-gray-400">({{ taskWorkLog.length }})</span>
              </div>
              <ChevronRight class="h-3.5 w-3.5 text-gray-400 transition-transform duration-150" :class="showWorkLog ? 'rotate-90' : ''" />
            </button>
            <div v-if="showWorkLog" class="px-3 pb-2 space-y-1.5 max-h-44 overflow-y-auto">
              <div v-if="!taskWorkLog.length" class="text-center py-3 text-xs text-gray-400">Noch keine Einträge.</div>
              <div v-for="entry in taskWorkLog" :key="entry.id"
                   class="flex flex-col gap-1 py-1.5 border-t border-gray-55 dark:border-teal-955/20 first:border-t-0">
                
                <!-- Display mode -->
                <div v-if="editingWorkLog?.id !== entry.id" class="flex items-start gap-2">
                  <!-- Avatar -->
                  <div class="flex-shrink-0 w-5 h-5 rounded-full bg-brand/15 dark:bg-dark-brand/20 flex items-center justify-center text-[9px] font-bold text-brand dark:text-dark-brand select-none mt-0.5">
                    {{ getUserName(entry.user_id).split(' ').map(n=>n[0]).join('').toUpperCase().slice(0,2) }}
                  </div>
                  <div class="flex-grow min-w-0">
                    <div class="flex items-center gap-1.5 flex-wrap">
                      <span class="text-[11px] font-semibold text-gray-700 dark:text-gray-300">{{ getUserName(entry.user_id) }}</span>
                      <span class="text-[10px] font-bold tabular-nums px-1.5 py-0.5 bg-brand/10 dark:bg-dark-brand/15 text-brand dark:text-dark-brand rounded">
                        {{ (() => { const m=Math.round(Number(entry.hours||0)*60); const h=Math.floor(m/60); const mn=m%60; return h>0&&mn>0?h+'h '+mn+'m':h>0?h+'h':mn+'m' })() }}
                      </span>
                      <span class="text-[10px] text-gray-400 tabular-nums">
                        {{ new Date(entry.created_at || entry.date).toLocaleString('de-DE', {day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}) }}
                      </span>
                      <!-- Edit trigger -->
                      <button v-if="isAdmin || entry.user_id === currentUser?.id"
                              type="button" @click="startEditWorkLog(entry)"
                              class="text-[10px] text-brand dark:text-dark-brand hover:underline font-bold ml-auto cursor-pointer select-none">
                        Ändern
                      </button>
                    </div>
                    <p v-if="entry.description" class="text-[10px] text-gray-500 dark:text-gray-550 italic mt-0.5 truncate">„{{ entry.description }}"</p>
                  </div>
                </div>

                <!-- Edit Mode inline -->
                <div v-else class="bg-gray-50 dark:bg-black/50 p-2 rounded-lg border border-teal-950/40 space-y-2">
                  <div class="flex items-center gap-1">
                    <input type="number" min="0" max="99" v-model.number="editLogH" class="w-10 border border-gray-200 dark:border-teal-950 bg-white dark:bg-black rounded p-1 text-[11px] font-bold text-center" />
                    <span class="text-[10px] text-gray-400 font-bold select-none">h</span>
                    <input type="number" min="0" max="59" step="5" v-model.number="editLogM" class="w-10 border border-gray-200 dark:border-teal-950 bg-white dark:bg-black rounded p-1 text-[11px] font-bold text-center" />
                    <span class="text-[10px] text-gray-400 font-bold select-none">m</span>
                    <span class="text-[9px] text-gray-400 font-bold select-none ml-2">={{ formatHours(hmToDecimal(editLogH, editLogM)) }}</span>
                  </div>
                  <textarea v-model="editLogDesc" rows="2" class="w-full border border-gray-200 dark:border-teal-950 bg-white dark:bg-black rounded p-1 text-[11px] focus:outline-none" placeholder="Tätigkeitsbeschreibung…"></textarea>
                  <div class="flex justify-end gap-1.5">
                    <button type="button" @click="editingWorkLog = null" class="px-2 py-1 bg-white border border-gray-200 dark:bg-black dark:border-teal-955 rounded text-[10px] font-bold text-gray-500 cursor-pointer">Abbrechen</button>
                    <button type="button" @click="executeEditWorkLog" class="px-2.5 py-1 bg-brand dark:bg-dark-brand text-white dark:text-black rounded text-[10px] font-bold cursor-pointer">Speichern</button>
                  </div>
                </div>

              </div>
            </div>
          </div>

          <!-- ─ COMMENTS ─────────────────────────────────────────────────────── -->
          <div class="flex-grow min-h-0 flex flex-col overflow-hidden">
            <div class="flex items-center gap-2 px-4 py-2.5 border-b border-gray-100 dark:border-teal-955/60 flex-shrink-0">
              <MessageSquare class="h-3 w-3 text-gray-400" />
              <span class="text-[10px] font-bold text-gray-400 uppercase tracking-widest select-none">Kommentare</span>
              <span v-if="taskComments.length" class="text-[10px] font-bold text-gray-400 tabular-nums">({{ taskComments.length }})</span>
            </div>

            <!-- Comment list -->
            <div class="flex-grow overflow-y-auto px-3 py-2 space-y-2 min-h-0">
              <div v-if="!taskComments.length" class="text-center pt-6 text-xs text-gray-400">Noch keine Kommentare.</div>
              <div v-for="comm in taskComments" :key="comm.id"
                   class="bg-gray-50 dark:bg-black/30 border border-gray-205 dark:border-teal-955/50 rounded-lg p-2.5 space-y-1">
                <div class="flex items-center justify-between">
                  <span class="text-[11px] font-bold text-gray-700 dark:text-gray-300">{{ getUserName(comm.author_id) }}</span>
                  <span class="text-[10px] text-gray-400 tabular-nums">{{ new Date(comm.created_at).toLocaleString('de-DE', {day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}) }}</span>
                </div>
                <p class="text-[11px] text-gray-650 dark:text-gray-400 break-words leading-relaxed">{{ comm.text }}</p>
              </div>
            </div>

            <!-- Comment input -->
            <div v-if="!isViewer" class="flex-shrink-0 border-t border-gray-100 dark:border-teal-955/60 p-3 space-y-2">
              <div class="flex items-center gap-1 text-[10px] text-gray-400">
                <span>@</span>
                <select v-model="selectedCommentUser" @change="addMention(selectedCommentUser); selectedCommentUser=''"
                        class="bg-transparent border-none text-brand dark:text-dark-brand font-bold focus:outline-none cursor-pointer text-[10px]">
                  <option value="">Erwähnen…</option>
                  <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
              </div>
              <div class="flex gap-1.5">
                <textarea v-model="newTaskCommentText" rows="2" placeholder="Kommentar…"
                          class="flex-grow border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand resize-none transition-colors"></textarea>
                <button type="button" @click="postTaskComment"
                        class="self-end px-2.5 py-1.5 bg-brand/10 hover:bg-brand/20 dark:bg-dark-brand/15 dark:hover:bg-dark-brand/25 text-brand dark:text-dark-brand rounded-lg text-xs font-bold cursor-pointer transition-colors select-none">
                  ↑
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <!-- ══ END DO-MODE ══════════════════════════════════════════════════════════ -->

      <!-- ══ EDIT-MODE ════════════════════════════════════════════════════════════ -->
      <div v-else class="overflow-y-auto flex-grow p-5 space-y-5">

        <!-- Title -->
        <div class="space-y-1.5">
          <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Titel</label>
          <input v-model="taskForm.title" type="text" required :disabled="isViewer"
                 placeholder="Aufgabentitel eingeben…"
                 class="w-full border border-gray-200 dark:border-teal-955 bg-transparent rounded-xl px-4 py-2.5 text-sm font-bold text-gray-900 dark:text-white focus:outline-none focus:border-brand dark:focus:border-dark-brand placeholder-gray-305 dark:placeholder-gray-600 transition-colors" />
        </div>

        <!-- Project / Status / Priority -->
        <div class="grid grid-cols-3 gap-3">
          <div class="space-y-1.5">
            <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Projekt</label>
            <select v-model="taskForm.project" :disabled="isViewer"
                    class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
              <option v-for="proj in projects" :key="proj" :value="proj">{{ proj }}</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Status</label>
            <select v-model="taskForm.status" :disabled="isViewer"
                    class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
              <option value="todo">Zu Tun</option>
              <option value="in-progress">In Bearbeitung</option>
              <option value="done">Erledigt</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Priorität</label>
            <select v-model="taskForm.priority" :disabled="isViewer"
                    class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
              <option value="low">Niedrig</option>
              <option value="medium">Mittel</option>
              <option value="high">Hoch</option>
            </select>
          </div>
        </div>

        <!-- Due date + assignees -->
        <div class="space-y-3 p-4 bg-gray-50/40 dark:bg-black/20 rounded-2xl border border-gray-155 dark:border-teal-955/50">
          <div class="flex items-center justify-between">
            <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider select-none">Zuweisung & Fälligkeit</span>
            <label class="flex items-center gap-2 cursor-pointer select-none">
              <input type="checkbox" v-model="isMultiAssign" :disabled="isViewer" class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5 cursor-pointer" />
              <span class="text-[11px] text-gray-505 font-semibold">Mehrere</span>
            </label>
          </div>
          <div v-if="!isMultiAssign" class="grid grid-cols-3 gap-3">
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Fälligkeit</label>
              <input type="date" v-model="taskForm.due_date" :disabled="isViewer"
                     class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
            </div>
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Benutzer</label>
              <select v-model="taskForm.assignee_user" :disabled="isViewer"
                      class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
                <option value="">Kein Benutzer</option>
                <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
              </select>
            </div>
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Team</label>
              <select v-model="taskForm.assignee_team" :disabled="isViewer"
                      class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand cursor-pointer transition-colors">
                <option value="">Kein Team</option>
                <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
              </select>
            </div>
          </div>
          <div class="space-y-3" v-else>
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Fälligkeit</label>
              <input type="date" v-model="taskForm.due_date" :disabled="isViewer"
                     class="w-40 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-2">
                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Benutzer</label>
                <div class="flex flex-wrap gap-1.5 max-h-32 overflow-y-auto">
                  <label v-for="u in users" :key="u.id" class="flex items-center gap-1.5 px-2 py-1.5 bg-white dark:bg-black border border-gray-200 dark:border-teal-955 rounded-lg text-[11px] font-semibold cursor-pointer hover:border-brand dark:hover:border-dark-brand transition-colors select-none">
                    <input type="checkbox" :value="u.id" v-model="selectedUserIds" :disabled="isViewer" class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5 cursor-pointer" />
                    {{ u.name }}
                  </label>
                </div>
              </div>
              <div class="space-y-2">
                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Teams</label>
                <div class="flex flex-wrap gap-1.5 max-h-32 overflow-y-auto">
                  <label v-for="t in teams" :key="t.id" class="flex items-center gap-1.5 px-2 py-1.5 bg-white dark:bg-black border border-gray-200 dark:border-teal-955 rounded-lg text-[11px] font-semibold cursor-pointer hover:border-brand dark:hover:border-dark-brand transition-colors select-none">
                    <input type="checkbox" :value="t.id" v-model="selectedTeamIds" :disabled="isViewer" class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5 cursor-pointer" />
                    👥 {{ t.name }}
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Time planning (H+M) -->
        <div class="space-y-3 p-4 bg-gray-50/40 dark:bg-black/20 rounded-2xl border border-gray-155 dark:border-teal-955/50">
          <span class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider select-none">Zeitplanung</span>
          <div class="grid grid-cols-2 gap-4">
            <div class="space-y-2">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Geplante Zeit</label>
              <div class="flex items-center gap-2">
                <div class="flex items-center gap-1.5 flex-1">
                  <input type="number" min="0" max="9999" step="1" v-model.number="plannedH" :disabled="isViewer" @input="syncPlannedToForm"
                         class="w-16 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-2 py-2 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                  <span class="text-[11px] text-gray-500 font-bold select-none">Std.</span>
                </div>
                <div class="flex items-center gap-1.5 flex-1">
                  <input type="number" min="0" max="59" step="5" v-model.number="plannedM" :disabled="isViewer" @input="syncPlannedToForm"
                         class="w-16 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-2 py-2 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                  <span class="text-[11px] text-gray-500 font-bold select-none">Min.</span>
                </div>
              </div>
              <p class="text-[10px] text-gray-400">= {{ taskForm.planned_hours > 0 ? formatHours(taskForm.planned_hours) : '0m' }}</p>
            </div>
            <div class="space-y-2">
              <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Erfasste Zeit</label>
              <div class="flex items-center gap-2">
                <div class="flex items-center gap-1.5 flex-1">
                  <input type="number" min="0" max="9999" step="1" v-model.number="spentH" :disabled="isViewer" @input="syncSpentToForm"
                         class="w-16 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-2 py-2 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                  <span class="text-[11px] text-gray-505 font-bold select-none">Std.</span>
                </div>
                <div class="flex items-center gap-1.5 flex-1">
                  <input type="number" min="0" max="59" step="5" v-model.number="spentM" :disabled="isViewer" @input="syncSpentToForm"
                         class="w-16 border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-2 py-2 text-xs font-bold text-center focus:outline-none focus:border-brand dark:focus:border-dark-brand transition-colors" />
                  <span class="text-[11px] text-gray-550 font-bold select-none">Min.</span>
                </div>
              </div>
              <p class="text-[10px] text-gray-400">= {{ taskForm.spent_hours > 0 ? formatHours(taskForm.spent_hours) : '0m' }}</p>
            </div>
          </div>
        </div>

        <!-- Subtasks editor -->
        <div class="space-y-3">
          <div class="flex items-center justify-between">
            <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Unteraufgaben</label>
            <button v-if="!isViewer" type="button" @click="addSubtaskLevel1"
                    class="flex items-center gap-1 text-[11px] text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer select-none">
              <Plus class="h-3 w-3" /> Unteraufgabe
            </button>
          </div>
          <div class="text-center py-4 text-xs text-gray-400 bg-gray-50/40 dark:bg-black/10 rounded-xl border border-dashed border-gray-200 dark:border-teal-955/40" v-if="!taskForm.subtasks || !taskForm.subtasks.length">Keine Unteraufgaben.</div>
          <div class="space-y-2" v-else>
            <div v-for="(sub1, idx1) in taskForm.subtasks" :key="sub1.id"
                 class="bg-gray-50 dark:bg-black/40 border border-gray-155 dark:border-teal-955/65 rounded-xl overflow-hidden">
              <div class="flex items-center gap-2 px-3 py-2.5">
                <input type="checkbox" v-model="sub1.done" :disabled="isViewer" class="rounded text-brand dark:text-dark-brand focus:ring-brand h-4 w-4 flex-shrink-0 cursor-pointer" />
                <input type="text" v-model="sub1.title" :disabled="isViewer" placeholder="Unteraufgabe beschreiben…"
                       class="flex-grow bg-transparent border-b border-transparent hover:border-gray-300 dark:hover:border-teal-900 focus:border-brand dark:focus:border-dark-brand text-xs font-bold focus:outline-none py-0.5 transition-colors" />
                <button v-if="!isViewer" type="button" @click="addSubtaskLevel2(sub1)"
                        class="flex-shrink-0 text-[10px] bg-brand/10 hover:bg-brand/20 dark:bg-dark-brand/15 text-brand dark:text-dark-brand px-2 py-0.5 rounded font-bold cursor-pointer transition-colors">
                  + Detail
                </button>
                <button v-if="!isViewer" type="button" @click="removeSubtaskLevel1(idx1)" class="flex-shrink-0 text-red-400 hover:text-red-600 p-0.5 cursor-pointer transition-colors">
                  <Trash2 class="h-3.5 w-3.5" />
                </button>
              </div>
              <div class="px-3 pb-2 space-y-1 border-t border-gray-200 dark:border-teal-955/40" v-if="sub1.subtasks && sub1.subtasks.length">
                <div v-for="(sub2, idx2) in sub1.subtasks" :key="sub2.id" class="flex items-center gap-2 pl-5 pt-1.5">
                  <input type="checkbox" v-model="sub2.done" :disabled="isViewer" class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5 flex-shrink-0 cursor-pointer" />
                  <input type="text" v-model="sub2.title" :disabled="isViewer" placeholder="Detail beschreiben…"
                         class="flex-grow bg-transparent border-b border-transparent hover:border-gray-300 dark:hover:border-teal-900 focus:border-brand dark:focus:border-dark-brand text-[11px] text-gray-600 dark:text-gray-400 focus:outline-none py-0.5 transition-colors" />
                  <button v-if="!isViewer" type="button" @click="removeSubtaskLevel2(sub1, idx2)" class="flex-shrink-0 text-red-400 hover:text-red-650 p-0.5 cursor-pointer transition-colors">
                    <Trash2 class="h-3 w-3" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Description textarea -->
        <div class="space-y-1.5">
          <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Beschreibung (Markdown)</label>
          <textarea v-model="taskForm.body" rows="5" :disabled="isViewer"
                    placeholder="Aufgabenbeschreibung. Markdown: **fett**, - Liste…"
                    class="w-full border border-gray-200 dark:border-teal-955 bg-white dark:bg-black rounded-xl px-4 py-3 text-xs font-mono text-gray-700 dark:text-gray-300 focus:outline-none focus:border-brand dark:focus:border-dark-brand resize-none transition-colors"></textarea>
        </div>
      </div>
      <!-- ══ END EDIT-MODE ═════════════════════════════════════════════════════ -->

      <!-- ═══ FOOTER ═══════════════════════════════════════════════════════════ -->
      <footer class="flex-shrink-0 px-5 py-2.5 bg-gray-50 dark:bg-black/50 border-t border-gray-200 dark:border-teal-955 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <button v-if="isEditing && !isViewer" type="button" @click="emit('delete', taskForm)"
                  class="flex items-center gap-1.5 px-3 py-1.5 bg-red-50 dark:bg-red-950/20 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-900/50 rounded-lg text-xs font-bold cursor-pointer hover:bg-red-100 dark:hover:bg-red-955/40 transition-colors select-none">
            <Trash2 class="h-3.5 w-3.5" /> Löschen
          </button>
          <button v-if="isEditing && !isViewer && isAdmin && taskForm.status === 'done' && !taskForm.archived"
                  type="button" @click="emit('archive', taskForm)"
                  class="flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 dark:bg-amber-955/20 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-900/50 rounded-lg text-xs font-bold cursor-pointer hover:bg-amber-100 dark:hover:bg-amber-955/40 transition-colors select-none">
            <Archive class="h-3.5 w-3.5" /> Archivieren
          </button>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" @click="emit('close')"
                  class="px-4 py-1.5 bg-white dark:bg-black text-gray-600 dark:text-gray-400 border border-gray-200 dark:border-teal-955 rounded-lg text-xs font-bold cursor-pointer hover:bg-gray-50 dark:hover:bg-teal-955/30 transition-colors select-none">
            Abbrechen
          </button>
          <button v-if="!isViewer" type="button" @click="handleSave"
                  class="px-5 py-1.5 bg-brand dark:bg-dark-brand hover:opacity-90 text-white dark:text-black rounded-lg text-xs font-bold cursor-pointer transition-opacity select-none">
            Speichern
          </button>
        </div>
      </footer>
    </div>
  </div>
</template>

<style scoped>
@keyframes slideUp {
  from { opacity: 0; transform: translateY(12px) scale(0.98); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}
</style>
