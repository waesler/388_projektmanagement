<script setup>
import { ref, watch, onUnmounted, computed } from 'vue'
import { Trash2, Play, Square, Clock, Archive } from 'lucide-vue-next'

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

// Multi-Assignee States
const isMultiAssign = ref(false)
const selectedUserIds = ref([])
const selectedTeamIds = ref([])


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

// Task comments state
const taskComments = ref([])
const newTaskCommentText = ref('')
const selectedCommentUser = ref('')

const getUserName = (id) => {
  const user = props.users.find(u => u.id === id)
  return user ? user.name : id
}

const loadTaskComments = async () => {
  if (!props.isEditing || !props.taskForm.id || !props.apiBase) {
    taskComments.value = []
    return
  }
  try {
    const res = await fetch(`${props.apiBase}?action=get_task_comments&project=${encodeURIComponent(props.taskForm.project)}&task_id=${encodeURIComponent(props.taskForm.id)}`)
    const data = await res.json()
    if (data.comments) {
      taskComments.value = data.comments
    }
  } catch (err) {
    console.error('Failed loading task comments:', err)
  }
}

// Time tracking state & logic
const timerInterval = ref(null)
const liveSessionSeconds = ref(0)

const formatTime = (seconds) => {
  const hrs = Math.floor(seconds / 3600)
  const mins = Math.floor((seconds % 3600) / 60)
  const secs = seconds % 60
  return `${hrs.toString().padStart(2, '0')}:${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`
}

const formatHoursDecimal = (hoursDecimal) => {
  if (hoursDecimal === undefined || hoursDecimal === null || isNaN(hoursDecimal)) return '0 Min.'
  const totalMinutes = Math.round(hoursDecimal * 60)
  const hrs = Math.floor(totalMinutes / 60)
  const mins = totalMinutes % 60
  if (hrs > 0) {
    return `${hrs} Std. ${mins} Min.`
  }
  return `${mins} Min.`
}

const liveTotalSpentHours = computed(() => {
  const base = Number(props.taskForm.spent_hours || 0)
  const sessionHours = liveSessionSeconds.value / 3600
  return base + sessionHours
})

const startTicking = () => {
  if (timerInterval.value) clearInterval(timerInterval.value)
  if (!props.taskForm.timer_start) {
    liveSessionSeconds.value = 0
    return
  }
  const startTime = new Date(props.taskForm.timer_start).getTime()
  
  const tick = () => {
    const now = Date.now()
    const diffMs = now - startTime
    liveSessionSeconds.value = Math.max(0, Math.floor(diffMs / 1000))
  }
  
  tick()
  timerInterval.value = setInterval(tick, 1000)
}

const stopTicking = () => {
  if (timerInterval.value) {
    clearInterval(timerInterval.value)
    timerInterval.value = null
  }
  liveSessionSeconds.value = 0
}

const toggleTimer = async () => {
  if (props.isViewer) return
  
  if (props.taskForm.timer_start) {
    // Stop the timer
    const startTime = new Date(props.taskForm.timer_start).getTime()
    const elapsedSeconds = Math.max(0, Math.floor((Date.now() - startTime) / 1000))
    const elapsedHours = elapsedSeconds / 3600
    
    props.taskForm.spent_hours = Number((Number(props.taskForm.spent_hours || 0) + elapsedHours).toFixed(4))
    props.taskForm.timer_start = ''
  } else {
    // Start the timer
    props.taskForm.timer_start = new Date().toISOString()
  }
  
  // Save silently
  try {
    const res = await fetch(`${props.apiBase}?action=save_task`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify(props.taskForm)
    })
    if (res.ok) {
      emit('commentAdded') // refresh parent's tasks list
    }
  } catch (err) {
    console.error('Error toggling timer:', err)
  }
}

// Watch for changes in timer_start to start/stop ticking
watch(() => props.taskForm.timer_start, (newVal) => {
  if (newVal) {
    startTicking()
  } else {
    stopTicking()
  }
}, { immediate: true })

watch(() => props.show, (newShow) => {
  if (newShow) {
    loadTaskComments()
    if (props.taskForm.timer_start) {
      startTicking()
    }
    
    // Parse multiple assignees
    const usersStr = props.taskForm.assignee_users || ''
    const teamsStr = props.taskForm.assignee_teams || ''
    
    selectedUserIds.value = usersStr ? usersStr.split(',') : []
    selectedTeamIds.value = teamsStr ? teamsStr.split(',') : []
    
    if (selectedUserIds.value.length > 1 || selectedTeamIds.value.length > 1 || (selectedUserIds.value.length > 0 && selectedTeamIds.value.length > 0)) {
      isMultiAssign.value = true
    } else {
      isMultiAssign.value = false
      if (props.taskForm.assignee_user && selectedUserIds.value.length === 0) {
        selectedUserIds.value = [props.taskForm.assignee_user]
      }
      if (props.taskForm.assignee_team && selectedTeamIds.value.length === 0) {
        selectedTeamIds.value = [props.taskForm.assignee_team]
      }
    }
  } else {
    taskComments.value = []
    newTaskCommentText.value = ''
    stopTicking()
  }
})

watch(() => props.taskForm.id, () => {
  loadTaskComments()
})

const postTaskComment = async () => {
  if (!newTaskCommentText.value.trim() || !props.taskForm.id || !props.currentUser) return
  try {
    const res = await fetch(`${props.apiBase}?action=add_task_comment`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.taskForm.project,
        task_id: props.taskForm.id,
        task_title: props.taskForm.title,
        author_id: props.currentUser.id,
        text: newTaskCommentText.value
      })
    })
    
    if (res.ok) {
      newTaskCommentText.value = ''
      await loadTaskComments()
      emit('commentAdded')
    } else {
      const err = await res.json()
      alert('Error: ' + err.error)
    }
  } catch (err) {
    console.error('Error posting task comment:', err)
  }
}

const addMention = (userId) => {
  newTaskCommentText.value += ` @${userId} `
}

// Markdown rendering helper
const renderMarkdown = (text) => {
  if (!text) return ''
  // Bold
  let html = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
  // List
  html = html.replace(/^\s*[-*]\s+(.*)$/gm, '<li class="ml-4 list-disc">$1</li>')
  // Linebreaks
  html = html.split('\n').join('<br>')
  return html
}

const addSubtaskLevel1 = () => {
  if (!props.taskForm.subtasks) {
    props.taskForm.subtasks = []
  }
  props.taskForm.subtasks.push({
    id: 'sub1_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
    title: '',
    done: false,
    subtasks: []
  })
}

const addSubtaskLevel2 = (parent) => {
  if (!parent.subtasks) {
    parent.subtasks = []
  }
  parent.subtasks.push({
    id: 'sub2_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
    title: '',
    done: false
  })
}

const removeSubtaskLevel1 = (idx) => {
  props.taskForm.subtasks.splice(idx, 1)
}

const removeSubtaskLevel2 = (parent, idx) => {
  parent.subtasks.splice(idx, 1)
}
</script>

<template>
  <div v-if="show" class="fixed inset-0 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 z-50 overflow-y-auto">
    <div class="bg-white dark:bg-dark-surface rounded-2xl w-full max-w-4xl overflow-hidden flex flex-col shadow-2xl animate-in max-h-[90vh]">
      
      <!-- Modal Header -->
      <header class="bg-gray-50 dark:bg-black/55 border-b border-gray-200 dark:border-teal-950 px-5 py-3 flex items-center justify-between flex-shrink-0">
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">
          {{ isEditing ? 'Aufgabe bearbeiten' : 'Neue Aufgabe erstellen' }}
        </h3>
        <button @click="emit('close')" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
      </header>

      <!-- Modal Body Form -->
      <form @submit.prevent="emit('save')" class="overflow-y-auto p-5 space-y-4 flex-grow">
        
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Aufgabentitel</label>
          <input 
            v-model="taskForm.title" 
            type="text" 
            required 
            :disabled="isViewer"
            placeholder="z.B. Backend-API erweitern" 
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3.5 py-1.5 text-xs font-bold focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          >
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Projektordner</label>
            <select 
              v-model="taskForm.project"
              :disabled="isViewer"
              class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
            >
              <option v-for="proj in projects" :key="proj" :value="proj">{{ proj }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Workflow-Status</label>
            <select 
              v-model="taskForm.status"
              :disabled="isViewer"
              class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
            >
              <option value="todo">Zu Tun</option>
              <option value="in-progress">In Bearbeitung</option>
              <option value="done">Erledigt</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Priorität</label>
            <select 
              v-model="taskForm.priority"
              :disabled="isViewer"
              class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
            >
              <option value="low">Niedrig</option>
              <option value="medium">Mittel</option>
              <option value="high">Hoch</option>
            </select>
          </div>
        </div>

        <!-- DUE DATE & ASSIGNEES -->
        <div class="space-y-4">
          <!-- Toggle Multi-Assign -->
          <div class="flex items-center justify-between bg-gray-55/10 dark:bg-black/25 p-3 border border-gray-200 dark:border-teal-950/65 rounded-xl select-none">
            <span class="text-xs font-bold text-gray-700 dark:text-gray-250">Mehrere Personen oder Teams zuweisen</span>
            <label class="relative inline-flex items-center cursor-pointer">
              <input 
                type="checkbox" 
                v-model="isMultiAssign" 
                :disabled="isViewer"
                class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-4 w-4"
              >
              <span class="ml-2 text-xs font-semibold text-gray-500 dark:text-gray-400">Aktivieren</span>
            </label>
          </div>

          <!-- Single assignment layout -->
          <div v-if="!isMultiAssign" class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
              <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Fälligkeitstermin</label>
              <input 
                v-model="taskForm.due_date"
                type="date"
                :disabled="isViewer"
                class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
              >
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Zuweisung Benutzer</label>
              <select 
                v-model="taskForm.assignee_user"
                :disabled="isViewer"
                class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
              >
                <option value="">Kein Benutzer</option>
                <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Zuweisung Team</label>
              <select 
                v-model="taskForm.assignee_team"
                :disabled="isViewer"
                class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
              >
                <option value="">Kein Team</option>
                <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.name }}</option>
              </select>
            </div>
          </div>

          <!-- Multi-assignment layout -->
          <div v-else class="space-y-4 p-4 border border-gray-200 dark:border-teal-950 bg-gray-50/20 dark:bg-black/10 rounded-xl">
            <div>
              <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Fälligkeitstermin</label>
              <input 
                v-model="taskForm.due_date"
                type="date"
                :disabled="isViewer"
                class="w-48 border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
              >
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <!-- Users Checklist -->
              <div class="space-y-2">
                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Benutzer zuweisen</label>
                <div class="flex flex-wrap gap-2 max-h-[160px] overflow-y-auto pr-1">
                  <label 
                    v-for="u in users" 
                    :key="u.id" 
                    class="flex items-center gap-2 px-2.5 py-1.5 bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg text-xs font-semibold cursor-pointer hover:border-brand dark:hover:border-dark-brand transition-colors select-none"
                  >
                    <input 
                      type="checkbox" 
                      :value="u.id" 
                      v-model="selectedUserIds" 
                      :disabled="isViewer"
                      class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-3.5 w-3.5"
                    >
                    <span>👤 {{ u.name }}</span>
                  </label>
                </div>
              </div>

              <!-- Teams Checklist -->
              <div class="space-y-2">
                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Teams zuweisen</label>
                <div class="flex flex-wrap gap-2 max-h-[160px] overflow-y-auto pr-1">
                  <label 
                    v-for="t in teams" 
                    :key="t.id" 
                    class="flex items-center gap-2 px-2.5 py-1.5 bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg text-xs font-semibold cursor-pointer hover:border-brand dark:hover:border-dark-brand transition-colors select-none"
                  >
                    <input 
                      type="checkbox" 
                      :value="t.id" 
                      v-model="selectedTeamIds" 
                      :disabled="isViewer"
                      class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-3.5 w-3.5"
                    >
                    <span>👥 {{ t.name }}</span>
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- TIME TRACKING & PLANNING -->
        <div class="border-t border-gray-200 dark:border-teal-950 pt-3.5 space-y-3">
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">Zeitplanung & Erfassung</label>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end bg-gray-50/50 dark:bg-black/20 p-3 border border-gray-250 dark:border-teal-950 rounded-xl">
            <!-- Planned Hours -->
            <div>
              <label class="block text-[11px] font-semibold text-gray-400 mb-1 flex items-center gap-1">Geplante Zeit (Stunden)</label>
              <div class="relative">
                <input 
                  v-model="taskForm.planned_hours"
                  type="number"
                  step="0.25"
                  min="0"
                  :disabled="isViewer"
                  placeholder="0.00"
                  class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg pl-3 pr-10 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
                >
                <span class="absolute inset-y-0 right-3 flex items-center text-[10px] text-gray-400 font-bold select-none">Std.</span>
              </div>
              <p class="text-[10px] text-gray-450 mt-1 select-none font-medium">Plan: {{ formatHoursDecimal(taskForm.planned_hours) }}</p>
            </div>

            <!-- Spent Hours Override -->
            <div>
              <label class="block text-[11px] font-semibold text-gray-400 mb-1 flex items-center gap-1">Erfasste Zeit (Stunden)</label>
              <div class="relative">
                <input 
                  v-model="taskForm.spent_hours"
                  type="number"
                  step="0.01"
                  min="0"
                  :disabled="isViewer"
                  placeholder="0.00"
                  class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg pl-3 pr-10 py-1.5 text-xs focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden font-bold"
                >
                <span class="absolute inset-y-0 right-3 flex items-center text-[10px] text-gray-400 font-bold select-none">Std.</span>
              </div>
              <p class="text-[10px] text-gray-450 mt-1 select-none font-medium">Bisher: {{ formatHoursDecimal(taskForm.spent_hours) }}</p>
            </div>

            <!-- Active Timer Session / Button -->
            <div class="flex flex-col gap-1.5">
              <label class="block text-[11px] font-semibold text-gray-400">Zeitmessung (Live-Timer)</label>
              <div v-if="taskForm.id" class="flex items-center gap-2">
                <!-- Start/Stop Button -->
                <button 
                  type="button"
                  @click="toggleTimer"
                  :disabled="isViewer"
                  :class="[
                    taskForm.timer_start 
                      ? 'bg-red-500 hover:bg-red-650 text-white border-red-600' 
                      : 'bg-emerald-600 hover:bg-emerald-700 dark:bg-emerald-650 dark:hover:bg-emerald-750 text-white border-emerald-700'
                  ]"
                  class="flex-grow flex items-center justify-center gap-2 border px-3 py-1.5 rounded-lg text-xs font-bold transition-all shadow-xs cursor-pointer select-none"
                >
                  <span v-if="taskForm.timer_start" class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
                  </span>
                  <Play v-else class="h-3.5 w-3.5 fill-current" />
                  <span>{{ taskForm.timer_start ? 'Stoppen (' + formatTime(liveSessionSeconds) + ')' : 'Timer starten' }}</span>
                </button>
              </div>
              <div v-else class="text-[10px] text-gray-400 italic py-1.5 text-center">Timer erst nach dem Erstellen verfügbar.</div>
            </div>
          </div>

          <!-- Progress bar planned vs spent -->
          <div v-if="taskForm.planned_hours > 0" class="space-y-1.5">
            <div class="flex items-center justify-between text-[10px] font-bold text-gray-400">
              <span class="uppercase">Fortschritt geplante Zeit</span>
              <span :class="[liveTotalSpentHours > taskForm.planned_hours ? 'text-red-500 font-bold' : 'text-gray-400']">
                {{ formatHoursDecimal(liveTotalSpentHours) }} von {{ formatHoursDecimal(taskForm.planned_hours) }} ({{ Math.round((liveTotalSpentHours / taskForm.planned_hours) * 100) }}%)
              </span>
            </div>
            <div class="w-full bg-gray-200 dark:bg-black rounded-full h-2.5 overflow-hidden border border-gray-300 dark:border-teal-950/60 relative">
              <div 
                :class="[
                  liveTotalSpentHours > taskForm.planned_hours 
                    ? 'bg-red-500 dark:bg-red-650' 
                    : 'bg-brand dark:bg-dark-brand'
                ]"
                class="h-full rounded-full transition-all duration-300"
                :style="{ width: `${Math.min(100, Math.round((liveTotalSpentHours / taskForm.planned_hours) * 100))}%` }"
              ></div>
            </div>
            <p v-if="liveTotalSpentHours > taskForm.planned_hours" class="text-[9px] text-red-500 font-semibold uppercase tracking-wider flex items-center gap-1 select-none">
              ⚠️ Geplante Stunden um {{ formatHoursDecimal(liveTotalSpentHours - taskForm.planned_hours) }} überschritten!
            </p>
          </div>
        </div>

        <!-- SUBTASKS: Nested checklist editor -->
        <div class="border-t border-gray-200 dark:border-teal-950 pt-3.5 space-y-3">
          <div class="flex items-center justify-between">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">Unteraufgaben (Max. 2 Ebenen)</label>
            <button 
              v-if="!isViewer"
              type="button" 
              @click="addSubtaskLevel1"
              class="text-xs text-brand dark:text-dark-brand hover:underline font-bold flex items-center gap-1 cursor-pointer"
            >
              + Haupt-Unteraufgabe
            </button>
          </div>

          <div v-if="!taskForm.subtasks || taskForm.subtasks.length === 0" class="text-xs text-gray-400 dark:text-gray-550 py-2.5 text-center">
            Keine Unteraufgaben hinzugefügt.
          </div>

          <!-- List Level 1 -->
          <div v-else class="space-y-2">
            <div 
              v-for="(sub1, idx1) in taskForm.subtasks" 
              :key="sub1.id" 
              class="p-3 bg-gray-50 dark:bg-black/60 border border-gray-250 dark:border-teal-950 rounded-xl space-y-2"
            >
              <!-- Level 1 subtask row -->
              <div class="flex items-center gap-2">
                <input 
                  type="checkbox" 
                  v-model="sub1.done" 
                  :disabled="isViewer"
                  class="rounded text-brand dark:text-dark-brand focus:ring-brand h-4 w-4"
                >
                <input 
                  type="text" 
                  v-model="sub1.title" 
                  required 
                  :disabled="isViewer"
                  placeholder="Haupt-Unteraufgabe beschreiben..." 
                  class="bg-transparent border-b border-transparent hover:border-gray-300 dark:hover:border-teal-900 focus:border-brand dark:focus:border-dark-brand text-xs font-bold w-full py-0.5 focus:outline-hidden"
                >
                
                <button 
                  v-if="!isViewer"
                  type="button" 
                  @click="addSubtaskLevel2(sub1)" 
                  class="text-[10px] bg-brand/10 hover:bg-brand/20 dark:bg-dark-brand/15 dark:hover:bg-dark-brand/25 text-brand dark:text-dark-brand px-2 py-0.5 rounded font-bold whitespace-nowrap cursor-pointer"
                >
                  + Detail
                </button>
                
                <button 
                  v-if="!isViewer"
                  type="button" 
                  @click="removeSubtaskLevel1(idx1)" 
                  class="text-red-500 hover:text-red-700 p-0.5 cursor-pointer"
                >
                  <Trash2 class="h-3.5 w-3.5" />
                </button>
              </div>

              <!-- Level 2 nested list -->
              <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-4 space-y-1 border-l-2 border-gray-200 dark:border-teal-950/60">
                <div 
                  v-for="(sub2, idx2) in sub1.subtasks" 
                  :key="sub2.id" 
                  class="flex items-center gap-2"
                >
                  <input 
                    type="checkbox" 
                    v-model="sub2.done" 
                    :disabled="isViewer"
                    class="rounded text-brand dark:text-dark-brand focus:ring-brand h-3.5 w-3.5"
                  >
                  <input 
                    type="text" 
                    v-model="sub2.title" 
                    required 
                    :disabled="isViewer"
                    placeholder="Detail-Unteraufgabe beschreiben..." 
                    class="bg-transparent border-b border-transparent hover:border-gray-300 dark:hover:border-teal-900 focus:border-brand dark:focus:border-dark-brand text-[11px] w-full py-0.5 focus:outline-hidden text-gray-700 dark:text-gray-300"
                  >
                  
                  <button 
                    v-if="!isViewer"
                    type="button" 
                    @click="removeSubtaskLevel2(sub1, idx2)" 
                    class="text-red-500 hover:text-red-700 p-0.5 cursor-pointer"
                  >
                    <Trash2 class="h-3 w-3" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Description block -->
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Aufgabenbeschreibung (Markdown)</label>
          <textarea 
            v-model="taskForm.body"
            rows="3"
            :disabled="isViewer"
            placeholder="Geben Sie hier die Details der Aufgabe an. Markdown wird unterstützt."
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-1.5 text-xs font-mono focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:outline-hidden"
          ></textarea>
        </div>

        <!-- Markdown preview -->
        <div v-if="taskForm.body" class="p-3 bg-gray-50 dark:bg-black/50 rounded-lg border border-gray-200 dark:border-teal-950/70">
          <h4 class="text-[10px] font-bold text-gray-400 uppercase mb-1">Live-Vorschau Beschreibung:</h4>
          <div class="prose max-w-none text-xs" v-html="renderMarkdown(taskForm.body)"></div>
        </div>

        <!-- Task Comments Block (Diskussion) -->
        <div v-if="isEditing" class="border-t border-gray-200 dark:border-teal-950 pt-4 space-y-3">
          <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider flex items-center gap-1.5">
            <span>Diskussionsverlauf / Kommentare</span>
          </h4>

          <!-- List of comments -->
          <div class="space-y-2 max-h-36 overflow-y-auto pr-1">
            <div v-if="taskComments.length === 0" class="text-center py-3 text-xs text-gray-400">
              Noch keine Kommentare für diese Aufgabe. Verwenden Sie @Name, um jemanden zu taggen!
            </div>
            <div 
              v-else
              v-for="comm in taskComments" 
              :key="comm.id" 
              class="bg-gray-50 dark:bg-black/35 border border-gray-200 dark:border-teal-950/70 rounded-xl p-2.5 space-y-1 text-xs"
            >
              <div class="flex items-center justify-between">
                <span class="font-bold text-gray-800 dark:text-gray-200">👤 {{ getUserName(comm.author_id) }}</span>
                <span class="text-[9px] text-gray-400">{{ new Date(comm.created_at).toLocaleDateString('de-DE', {hour:'2-digit', minute:'2-digit'}) }}</span>
              </div>
              <p class="text-gray-650 dark:text-gray-300 break-words">{{ comm.text }}</p>
            </div>
          </div>

          <!-- Add task comment input -->
          <div class="space-y-1.5 pt-2 border-t border-gray-155 dark:border-teal-950/55">
            <!-- Tag user select helper -->
            <div class="flex items-center gap-1.5 text-[10px] text-gray-500">
              <span>User taggen:</span>
              <select 
                v-model="selectedCommentUser" 
                @change="addMention(selectedCommentUser); selectedCommentUser=''"
                class="bg-transparent border-none text-brand dark:text-dark-brand font-bold focus:outline-hidden cursor-pointer"
              >
                <option value="">Auswählen...</option>
                <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
              </select>
            </div>

            <div class="flex gap-2">
              <textarea 
                v-model="newTaskCommentText"
                rows="2"
                placeholder="Schreiben Sie einen Kommentar zu dieser Aufgabe..."
                class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-2.5 py-1.5 text-xs focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden text-gray-800 dark:text-gray-200"
              ></textarea>
            </div>
            
            <div class="flex justify-end">
              <button 
                type="button"
                @click="postTaskComment" 
                class="bg-brand/10 hover:bg-brand/20 dark:bg-dark-brand/15 dark:hover:bg-dark-brand/25 text-brand dark:text-dark-brand px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer"
              >
                Kommentar absenden
              </button>
            </div>
          </div>
        </div>

      </form>

      <!-- Footer Buttons -->
      <footer class="bg-gray-50 dark:bg-black/60 border-t border-gray-200 dark:border-teal-950 px-5 py-2.5 flex items-center justify-between flex-shrink-0">
        <div class="flex gap-2">
          <button 
            v-if="isEditing && !isViewer"
            type="button" 
            @click="emit('delete', taskForm)"
            class="bg-red-50 dark:bg-red-955/20 text-red-650 dark:text-red-400 border border-red-200 dark:border-red-900/50 px-3.5 py-1.5 rounded-lg font-bold text-xs cursor-pointer flex items-center gap-2"
          >
            <Trash2 class="h-4 w-4" /> Aufgabe löschen
          </button>
          <button 
            v-if="isEditing && !isViewer && isAdmin && taskForm.status === 'done' && !taskForm.archived"
            type="button" 
            @click="emit('archive', taskForm)"
            class="bg-amber-50 hover:bg-amber-105 dark:bg-amber-955/20 dark:hover:bg-amber-955/35 text-amber-700 dark:text-amber-350 border border-amber-200 dark:border-amber-950 px-3.5 py-1.5 rounded-lg font-bold text-xs cursor-pointer flex items-center gap-2 transition-colors"
            title="Diese erledigte Aufgabe archivieren"
          >
            <Archive class="h-4 w-4" /> Archivieren
          </button>
        </div>
        
        <div class="flex gap-2">
          <button 
            type="button" 
            @click="emit('close')"
            class="bg-white dark:bg-black text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-teal-950 px-3.5 py-1.5 rounded-lg font-bold text-xs cursor-pointer"
          >
            Abbrechen
          </button>
          <button 
            v-if="!isViewer"
            @click="handleSave"
            class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-4 py-1.5 rounded-lg font-bold text-xs cursor-pointer"
          >
            Speichern
          </button>
        </div>
      </footer>

    </div>
  </div>
</template>
