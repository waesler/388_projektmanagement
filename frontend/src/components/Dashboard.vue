<script setup>
import { ref, computed } from 'vue'
import { 
  Layers, 
  Clock, 
  CheckCircle, 
  AlertTriangle,
  FolderPlus,
  Calendar,
  Timer,
  ChevronRight,
  Check,
  AlertCircle,
  Play
} from 'lucide-vue-next'

const props = defineProps({
  tasks: Array,
  projects: Array
})

const emit = defineEmits(['openTask', 'selectProject'])

const formatHoursDecimal = (hoursDecimal) => {
  if (hoursDecimal === undefined || hoursDecimal === null || isNaN(hoursDecimal)) return '0 Std.'
  const totalMinutes = Math.round(hoursDecimal * 60)
  const hrs = Math.floor(totalMinutes / 60)
  const mins = totalMinutes % 60
  if (hrs > 0) {
    return `${hrs} Std. ${mins} Min.`
  }
  return `${mins} Min.`
}

const formatDateGerman = (dateStr) => {
  if (!dateStr) return ''
  const parts = dateStr.split('-')
  if (parts.length === 3) {
    return `${parts[2]}.${parts[1]}.${parts[0]}`
  }
  return dateStr
}

const parseProjectFolder = (projName) => {
  const parts = projName.split('_')
  if (parts.length >= 2 && !isNaN(parts[0]) && parts[0].length <= 6) {
    return {
      custId: parts[0],
      name: parts.slice(1).join('_')
    }
  }
  return {
    custId: 'Intern',
    name: projName
  }
}

// Date Range Filter States
const getOffsetDateString = (offsetDays) => {
  const d = new Date()
  d.setDate(d.getDate() + offsetDays)
  return d.toISOString().split('T')[0]
}

const filterStartDate = ref(getOffsetDateString(-7))
const filterEndDate = ref(getOffsetDateString(21))
const includeNoDueDate = ref(false)

const todayStr = new Date().toISOString().split('T')[0]

// Filtered tasks based on date range
const filteredTasks = computed(() => {
  if (!props.tasks) return []
  return props.tasks.filter(t => {
    const dueDate = t.frontmatter.due_date
    if (!dueDate) {
      return includeNoDueDate.value
    }
    return dueDate >= filterStartDate.value && dueDate <= filterEndDate.value
  })
})

// Metrics computed dynamically from filtered tasks
const totalTasksCount = computed(() => filteredTasks.value.length)
const inProgressTasksCount = computed(() => filteredTasks.value.filter(t => t.frontmatter.status === 'in-progress').length)
const completedTasksCount = computed(() => filteredTasks.value.filter(t => t.frontmatter.status === 'done').length)

const completionRate = computed(() => {
  const tot = totalTasksCount.value
  if (tot === 0) return 0
  return Math.round((completedTasksCount.value / tot) * 100)
})

const totalPlannedHours = computed(() => {
  return Number(filteredTasks.value.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0).toFixed(2))
})

const totalSpentHours = computed(() => {
  return Number(filteredTasks.value.reduce((sum, t) => sum + Number(t.frontmatter.spent_hours || 0), 0).toFixed(2))
})

// Overdue tasks within filtered tasks
const overdueTasks = computed(() => {
  return filteredTasks.value.filter(t => t.frontmatter.due_date && t.frontmatter.due_date < todayStr && t.frontmatter.status !== 'done')
})

// Active timers within filtered tasks
const activeTimerTasks = computed(() => {
  return filteredTasks.value.filter(t => t.frontmatter.timer_start)
})

// High priority tasks within filtered tasks
const highPriorityTasks = computed(() => {
  return filteredTasks.value.filter(t => t.frontmatter.priority === 'high' && t.frontmatter.status !== 'done')
})

// Rich project breakdown including status counts and budget status
const richProjectBreakdown = computed(() => {
  if (!props.projects || !props.tasks) return []
  
  return props.projects
    .filter(proj => proj !== 'All')
    .map(projName => {
      // Filter tasks in this project within the filtered tasks
      const projTasks = filteredTasks.value.filter(t => t.project === projName)
      const total = projTasks.length
      const done = projTasks.filter(t => t.frontmatter.status === 'done').length
      const rate = total === 0 ? 0 : Math.round((done / total) * 100)
      
      const planned = projTasks.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0)
      const spent = projTasks.reduce((sum, t) => sum + Number(t.frontmatter.spent_hours || 0), 0)
      
      const todo = projTasks.filter(t => t.frontmatter.status === 'todo').length
      const ip = projTasks.filter(t => t.frontmatter.status === 'in-progress').length
      
      const parsed = parseProjectFolder(projName)
      
      // Budget health status
      let budgetHealth = 'on-track' // on-track, warning, over-budget
      if (planned > 0) {
        if (spent > planned) {
          budgetHealth = 'over-budget'
        } else if (spent >= planned * 0.9) {
          budgetHealth = 'warning'
        }
      }
      
      return {
        name: projName,
        total,
        done,
        rate,
        planned: Number(planned.toFixed(2)),
        spent: Number(spent.toFixed(2)),
        custId: parsed.custId,
        displayName: parsed.name,
        todo,
        ip,
        budgetHealth
      }
    })
})
</script>

<template>
  <div class="p-6 md:p-8 space-y-10 max-w-7xl mx-auto w-full flex-grow flex flex-col">
    
    <!-- Header & Date Filter -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 border-b border-gray-200 dark:border-teal-950 pb-6 flex-shrink-0">
      <div>
        <h2 class="text-2xl font-extrabold tracking-tight text-gray-900 dark:text-white flex items-center gap-2">
          📊 Cockpit & Dashboard
        </h2>
        <p class="text-xs text-gray-500 mt-1">Multi-Projekt-Steuerung und strategische Workspace-Analysen.</p>
      </div>
      
      <!-- Date Filter Controls -->
      <div class="flex flex-wrap items-center gap-4 bg-gray-50 dark:bg-black/35 p-4 rounded-2xl border border-gray-150 dark:border-teal-950 text-xs font-semibold select-none text-gray-600 dark:text-gray-300">
        <div class="flex items-center gap-2">
          <span>Zeitraum:</span>
          <input 
            type="date" 
            v-model="filterStartDate"
            class="bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
          <span>bis</span>
          <input 
            type="date" 
            v-model="filterEndDate"
            class="bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
        </div>
        
        <label class="flex items-center gap-2 border-l border-gray-200 dark:border-teal-950/60 pl-4 cursor-pointer font-medium text-gray-500 dark:text-gray-400">
          <input 
            type="checkbox" 
            v-model="includeNoDueDate"
            class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer"
          >
          <span>Ohne Fälligkeit einbeziehen</span>
        </label>
      </div>

      <!-- Quick Info Bar -->
      <div v-if="projects && projects.length" class="flex items-center gap-4 text-xs font-semibold text-gray-450 bg-gray-50 dark:bg-black/35 p-3 rounded-2xl border border-gray-150 dark:border-teal-950 select-none">
        <div class="text-center px-3 border-r border-gray-200 dark:border-teal-950/60">
          <span class="block text-gray-800 dark:text-gray-200 text-sm font-bold">{{ projects.filter(p => p !== 'All').length }}</span>
          <span>Projekte</span>
        </div>
        <div class="text-center px-3 border-r border-gray-200 dark:border-teal-950/60">
          <span class="block text-gray-800 dark:text-gray-200 text-sm font-bold">{{ activeTimerTasks.length }}</span>
          <span>Aktive Timer</span>
        </div>
        <div class="text-center px-3">
          <span class="block text-red-500 text-sm font-bold">{{ overdueTasks.length }}</span>
          <span>Überfällig</span>
        </div>
      </div>
    </div>

    <!-- STRATEGIC OVERVIEW -->
    <section class="space-y-4 select-none">
      <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-dark-brand">
        <span>Strategische Gesamtübersicht</span>
      </div>
      
      <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
        <!-- Success rate / Progress -->
        <div class="bg-white dark:bg-dark-surface p-6 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs flex flex-col justify-between h-36">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Erfolgsquote</span>
            <span class="text-lg font-black text-brand dark:text-dark-brand">{{ completionRate }}%</span>
          </div>
          <div class="space-y-2">
            <div class="w-full bg-gray-100 dark:bg-black rounded-full h-3 overflow-hidden border border-gray-200 dark:border-teal-950">
              <div class="bg-brand dark:bg-dark-brand h-full rounded-full transition-all duration-500" :style="{ width: `${completionRate}%` }"></div>
            </div>
            <p class="text-[10px] text-gray-450">{{ completedTasksCount }} von {{ totalTasksCount }} Aufgaben erledigt</p>
          </div>
        </div>

        <!-- Time Efficiency / Budget Consumption -->
        <div class="bg-white dark:bg-dark-surface p-6 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs flex flex-col justify-between h-36">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Budget-Ausschöpfung</span>
            <span :class="[totalSpentHours > totalPlannedHours ? 'text-red-500 font-bold' : 'text-gray-900 dark:text-white font-bold']" class="text-lg font-black">
              {{ totalPlannedHours > 0 ? Math.round((totalSpentHours / totalPlannedHours) * 100) : 0 }}%
            </span>
          </div>
          <div class="space-y-2">
            <div class="w-full bg-gray-100 dark:bg-black rounded-full h-3 overflow-hidden border border-gray-200 dark:border-teal-950">
              <div :class="[totalSpentHours > totalPlannedHours ? 'bg-red-500' : 'bg-brand dark:bg-dark-brand']" class="h-full rounded-full transition-all duration-500" :style="{ width: `${totalPlannedHours > 0 ? Math.min(100, Math.round((totalSpentHours / totalPlannedHours) * 100)) : 0}%` }"></div>
            </div>
            <p class="text-[10px] text-gray-455">
              <span v-if="totalSpentHours > totalPlannedHours" class="text-red-500 font-bold">⚠️ Budget überschritten!</span>
              <span v-else>Verbleibend: {{ formatHoursDecimal(Math.max(0, totalPlannedHours - totalSpentHours)) }}</span>
            </p>
          </div>
        </div>

        <!-- Spent Time Total -->
        <div class="bg-white dark:bg-dark-surface p-6 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs flex items-center justify-between h-36">
          <div>
            <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Geleistete Arbeit (Ist)</p>
            <h3 class="text-2xl font-black text-gray-800 dark:text-white mt-2">{{ formatHoursDecimal(totalSpentHours) }}</h3>
            <p class="text-[10px] text-gray-450 mt-1">Echtzeit-Aufwände (Arbeitszeit)</p>
          </div>
          <div class="h-12 w-12 bg-red-50 dark:bg-red-955/10 text-red-500 rounded-xl flex items-center justify-center">
            <Clock class="h-6 w-6" />
          </div>
        </div>

        <!-- Planned Time Total -->
        <div class="bg-white dark:bg-dark-surface p-6 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs flex items-center justify-between h-36">
          <div>
            <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Aufwandsschätzung (Soll)</p>
            <h3 class="text-2xl font-black text-gray-800 dark:text-white mt-2">{{ formatHoursDecimal(totalPlannedHours) }}</h3>
            <p class="text-[10px] text-gray-450 mt-1">Veranschlagtes Gesamtzeitkontingent</p>
          </div>
          <div class="h-12 w-12 bg-teal-50 dark:bg-teal-955/20 text-teal-650 dark:text-teal-450 rounded-xl flex items-center justify-center">
            <Calendar class="h-6 w-6" />
          </div>
        </div>
      </div>
    </section>

    <!-- PROJECT STATUS & DETAILS -->
    <section class="space-y-4 select-none">
      <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-dark-brand">
        <span>Projekt-Status & Details</span>
      </div>
      
      <div class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-xs text-left border-collapse">
            <thead>
              <tr class="bg-gray-50/50 dark:bg-black/35 border-b border-gray-200 dark:border-teal-950 text-gray-400 font-bold uppercase tracking-wider text-[10px] select-none">
                <th class="py-4 px-5">Kundennummer</th>
                <th class="py-4 px-5">Projektname</th>
                <th class="py-4 px-5">Aufgaben-Status</th>
                <th class="py-4 px-5">Fortschritt</th>
                <th class="py-4 px-5">Zeiterfassung (Ist / Soll)</th>
                <th class="py-4 px-5 text-right">Aktion</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-teal-955/40">
              <tr 
                v-for="proj in richProjectBreakdown" 
                :key="proj.name"
                @click="emit('selectProject', proj.name)"
                class="hover:bg-gray-50/50 dark:hover:bg-black/20 cursor-pointer transition-colors group"
              >
                <!-- Kundennummer -->
                <td class="py-4 px-5 font-bold text-gray-500">
                  <span class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 px-2 py-0.5 rounded font-mono">
                    {{ proj.custId }}
                  </span>
                </td>
                <!-- Projektname -->
                <td class="py-4 px-5 font-extrabold text-gray-800 dark:text-gray-200 group-hover:text-brand dark:group-hover:text-dark-brand transition-colors text-sm">
                  {{ proj.displayName }}
                </td>
                <!-- Status Breakdown -->
                <td class="py-4 px-5">
                  <div class="flex items-center gap-1.5 font-bold text-[10px]">
                    <span v-if="proj.todo > 0" class="bg-amber-100 text-amber-800 dark:bg-amber-955/20 dark:text-amber-350 px-2 py-0.5 rounded" title="Zu Tun">
                      {{ proj.todo }} Offen
                    </span>
                    <span v-if="proj.ip > 0" class="bg-brand/10 text-brand dark:bg-dark-brand/10 dark:text-dark-brand px-2 py-0.5 rounded" title="In Bearbeitung">
                      {{ proj.ip }} Aktiv
                    </span>
                    <span v-if="proj.done > 0" class="bg-emerald-100 text-emerald-800 dark:bg-emerald-955/20 dark:text-emerald-350 px-2 py-0.5 rounded" title="Erledigt">
                      {{ proj.done }} Erledigt
                    </span>
                    <span v-if="proj.total === 0" class="text-gray-400 font-normal">-</span>
                  </div>
                </td>
                <!-- Progress -->
                <td class="py-4 px-5">
                  <div class="flex items-center gap-3">
                    <span class="font-bold text-[11px] text-gray-700 dark:text-gray-300 w-8">{{ proj.rate }}%</span>
                    <div class="w-24 bg-gray-100 dark:bg-black rounded-full h-2 overflow-hidden border border-gray-200 dark:border-teal-950">
                      <div class="bg-brand dark:bg-dark-brand h-full rounded-full" :style="{ width: `${proj.rate}%` }"></div>
                    </div>
                  </div>
                </td>
                <!-- Time tracking (Ist / Soll) -->
                <td class="py-4 px-5 font-semibold text-gray-650 dark:text-gray-300">
                  <div class="flex items-center gap-1.5">
                    <span :class="[proj.budgetHealth === 'over-budget' ? 'text-red-500 font-bold' : proj.budgetHealth === 'warning' ? 'text-amber-500 font-bold' : '']">
                      {{ formatHoursDecimal(proj.spent) }}
                    </span>
                    <span class="text-gray-400 font-normal">/</span>
                    <span class="text-gray-455">{{ proj.planned > 0 ? formatHoursDecimal(proj.planned) : '0' }}</span>
                    
                    <!-- Health status indicator -->
                    <span v-if="proj.budgetHealth === 'over-budget'" class="text-red-500" title="Zeitbudget überschritten!">⚠️</span>
                    <span v-else-if="proj.budgetHealth === 'warning'" class="text-amber-500" title="90% des Budgets erreicht">⏳</span>
                    <span v-else-if="proj.planned > 0 && proj.spent <= proj.planned" class="text-emerald-500" title="Im Budget">✓</span>
                  </div>
                </td>
                <!-- Drill-down click link -->
                <td class="py-4 px-5 text-right text-gray-400 group-hover:text-brand dark:group-hover:text-dark-brand transition-colors">
                  <span class="flex items-center justify-end gap-1 font-bold text-[11px]">
                    Öffnen <ChevronRight class="h-3.5 w-3.5" />
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- PRIORITIES & DEADLINES -->
    <section class="space-y-4">
      <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-gray-400 dark:text-dark-brand">
        <span>Prioritäten & Fristen</span>
      </div>
      
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Active timers column -->
        <div class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 p-6 shadow-xs flex flex-col">
          <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2 border-b border-gray-100 dark:border-teal-950/40 pb-2 flex-shrink-0">
            <Timer class="h-4.5 w-4.5 text-brand dark:text-dark-brand animate-pulse" /> Aktive Zeiterfassungen ({{ activeTimerTasks.length }})
          </h3>
          <div class="space-y-3 overflow-y-auto pr-1 flex-grow max-h-[360px]">
            <div v-if="activeTimerTasks.length === 0" class="text-center text-xs text-gray-400 py-12 select-none">
              Keine laufenden Zeiterfassungen.
            </div>
            <div 
              v-else
              v-for="task in activeTimerTasks" 
              :key="task.id"
              @click="emit('openTask', task)"
              class="p-4 bg-brand/5 dark:bg-dark-brand/5 border border-brand/20 dark:border-dark-brand/20 rounded-xl hover:border-brand dark:hover:border-dark-brand transition-colors cursor-pointer group flex items-center justify-between"
            >
              <div class="truncate pr-2">
                <span class="text-[9px] uppercase tracking-wider text-brand dark:text-dark-brand font-bold block">{{ task.project }}</span>
                <h4 class="font-bold text-xs text-gray-800 dark:text-gray-200 group-hover:text-brand dark:group-hover:text-dark-brand truncate mt-0.5">
                  {{ task.frontmatter.title }}
                </h4>
              </div>
              <span class="h-2 w-2 rounded-full bg-brand dark:bg-dark-brand animate-ping shrink-0"></span>
            </div>
          </div>
        </div>

        <!-- Overdue / Due soon column -->
        <div class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 p-6 shadow-xs flex flex-col">
          <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2 border-b border-gray-100 dark:border-teal-950/40 pb-2 flex-shrink-0">
            <Calendar class="h-4.5 w-4.5 text-amber-500" /> Überfällig oder Heute fällig ({{ overdueTasks.length }})
          </h3>
          <div class="space-y-3 overflow-y-auto pr-1 flex-grow max-h-[360px]">
            <div v-if="overdueTasks.length === 0" class="text-center text-xs text-gray-400 py-12 select-none">
              Keine überfälligen Aufgaben.
            </div>
            <div 
              v-else
              v-for="task in overdueTasks" 
              :key="task.id"
              @click="emit('openTask', task)"
              class="p-4 bg-amber-50/20 dark:bg-amber-955/10 border border-amber-100 dark:border-amber-950/50 rounded-xl hover:border-amber-300 dark:hover:border-amber-900/60 transition-colors flex flex-col justify-between gap-3 cursor-pointer group"
            >
              <div class="flex flex-col gap-1">
                <span class="text-[9px] uppercase tracking-wider text-amber-600 dark:text-amber-400 font-bold">{{ task.project }}</span>
                <h4 class="font-bold text-xs text-gray-800 dark:text-gray-200 group-hover:text-brand dark:group-hover:text-dark-brand truncate">
                  {{ task.frontmatter.title }}
                </h4>
              </div>
              <div class="flex items-center justify-between text-[10px] text-gray-505 select-none">
                <span class="flex items-center gap-1 font-bold text-red-500">
                  ⚠️ Überfällig: {{ formatDateGerman(task.frontmatter.due_date) }}
                </span>
                <span class="capitalize px-1.5 py-0.5 rounded text-[8px] bg-amber-100/60 dark:bg-amber-955/20 text-amber-700 dark:text-amber-350 font-bold border border-amber-200 dark:border-amber-950">
                  {{ task.frontmatter.status === 'todo' ? 'Zu Tun' : 'In Bearbeitung' }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- High Priority Tasks -->
        <div class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 p-6 shadow-xs flex flex-col">
          <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2 border-b border-gray-100 dark:border-teal-950/40 pb-2 flex-shrink-0">
            <AlertTriangle class="h-4.5 w-4.5 text-red-500" /> Dringliche Priorität (Hoch)
          </h3>
          <div class="space-y-3 overflow-y-auto pr-1 flex-grow max-h-[360px]">
            <div v-if="highPriorityTasks.length === 0" class="text-center text-xs text-gray-400 py-12 select-none">
              Keine dringenden Aufgaben.
            </div>
            <div 
              v-else
              v-for="task in highPriorityTasks" 
              :key="task.id"
              @click="emit('openTask', task)"
              class="p-4 bg-red-50/20 dark:bg-red-955/10 border border-red-100 dark:border-red-950/50 rounded-xl hover:border-red-300 dark:hover:border-red-900/60 transition-colors flex flex-col justify-between gap-3 cursor-pointer group"
            >
              <div class="flex flex-col gap-1">
                <span class="text-[9px] uppercase tracking-wider text-red-650 dark:text-red-400 font-bold">{{ task.project }}</span>
                <h4 class="font-bold text-xs text-gray-800 dark:text-gray-200 group-hover:text-brand dark:group-hover:text-dark-brand truncate">
                  {{ task.frontmatter.title }}
                </h4>
              </div>
              <div class="flex items-center justify-between text-[10px] text-gray-550 select-none">
                <span v-if="task.frontmatter.due_date" class="flex items-center gap-1 font-semibold">
                  📅 Bis: {{ formatDateGerman(task.frontmatter.due_date) }}
                </span>
                <span class="capitalize ml-auto px-1.5 py-0.5 rounded text-[8px] bg-red-100/60 dark:bg-red-955/20 text-red-700 dark:text-red-350 font-bold border border-red-200 dark:border-red-950">
                  {{ task.frontmatter.status === 'todo' ? 'Zu Tun' : 'In Bearbeitung' }}
                </span>
              </div>
            </div>
          </div>
        </div>

      </div>
    </section>

  </div>
</template>
