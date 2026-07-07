<script setup>
import { 
  Shield, 
  User as UserIcon, 
  Users as UsersIcon,
  Download
} from 'lucide-vue-next'

const props = defineProps({
  users: Array,
  teams: Array,
  isAdmin: Boolean
})

const emit = defineEmits([
  'startCreateUser', 
  'startEditUser', 
  'deleteUser', 
  'startCreateTeam', 
  'startEditTeam', 
  'deleteTeam',
  'downloadBackup'
])

const getUserName = (id) => {
  const user = props.users.find(u => u.id === id)
  return user ? user.name : id
}
</script>

<template>
  <div class="p-6 md:p-8 space-y-8 max-w-7xl mx-auto w-full">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-gray-100 dark:border-teal-950 pb-5">
      <div class="flex flex-col gap-1">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white flex items-center gap-2">
          <Shield class="h-5.5 w-5.5 text-brand dark:text-dark-brand" /> Administration Arbeitsbereich
        </h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Konfigurieren Sie Team-Eigenschaften, Benutzerberechtigungen, Rollen und globale Strukturen.</p>
      </div>
      
      <button 
        v-if="isAdmin"
        @click="emit('downloadBackup')"
        class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black font-bold px-4 py-2.5 rounded-xl text-xs flex items-center gap-2 shadow-sm transition-all cursor-pointer border border-brand/20 dark:border-dark-brand/20 self-start md:self-auto shrink-0"
      >
        <Download class="h-4 w-4" /> Backup (.zip) herunterladen
      </button>
    </div>

    <!-- Role Alert Block -->
    <div v-if="!isAdmin" class="bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-900/40 rounded-2xl p-6 text-center text-red-800 dark:text-red-300">
      <Shield class="h-10 w-10 text-red-500 mx-auto mb-3" />
      <p class="font-bold text-sm">Zugriff verweigert</p>
      <p class="text-xs mt-1">Sie müssen als <strong>Administrator</strong> angemeldet sein, um Benutzer und Teams zu verwalten.</p>
    </div>

    <!-- Admin dashboard CRUD grids -->
    <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-8">
      
      <!-- Column: Users CRUD -->
      <div class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="font-bold text-gray-900 dark:text-white flex items-center gap-2 text-sm">
            <UserIcon class="h-4.5 w-4.5 text-brand dark:text-dark-brand" /> Benutzerverwaltung
          </h3>
          <button 
            @click="emit('startCreateUser')" 
            class="bg-red-50 hover:bg-red-100 dark:bg-emerald-950/20 dark:hover:bg-emerald-900/30 text-brand dark:text-dark-brand px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer"
          >
            + Benutzer hinzufügen
          </button>
        </div>

        <!-- Users List Table -->
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="border-b border-gray-100 dark:border-teal-950 text-gray-400">
                <th class="py-2.5 font-semibold">Name</th>
                <th class="py-2.5 font-semibold">Rolle</th>
                <th class="py-2.5 font-semibold">E-Mail</th>
                <th class="py-2.5 text-right font-semibold">Aktionen</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-teal-950/70">
              <tr v-for="user in users" :key="user.id">
                <td class="py-3 font-semibold text-gray-800 dark:text-gray-200">{{ user.name }}</td>
                <td class="py-3 capitalize">
                  <span 
                    :class="[
                      user.role === 'admin' ? 'bg-purple-100 text-purple-800 dark:bg-purple-950/25 dark:text-purple-300' :
                      user.role === 'user' ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/25 dark:text-indigo-300' :
                      'bg-gray-100 text-gray-600 dark:bg-black dark:text-gray-400'
                    ]"
                    class="px-2 py-0.5 rounded font-medium text-[10px]"
                  >
                    {{ user.role === 'admin' ? 'Admin' : user.role === 'user' ? 'Benutzer' : 'Betrachter' }}
                  </span>
                </td>
                <td class="py-3 text-gray-500 dark:text-gray-400">{{ user.email }}</td>
                <td class="py-3 text-right space-x-2">
                  <button @click="emit('startEditUser', user)" class="text-brand dark:text-dark-brand hover:underline cursor-pointer font-bold">Bearbeiten</button>
                  <button @click="emit('deleteUser', user.id)" class="text-red-500 hover:text-red-700 hover:underline cursor-pointer font-bold">Löschen</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Column: Teams CRUD -->
      <div class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="font-bold text-gray-900 dark:text-white flex items-center gap-2 text-sm">
            <UsersIcon class="h-4.5 w-4.5 text-brand dark:text-dark-brand" /> Teams & Abteilungen
          </h3>
          <button 
            @click="emit('startCreateTeam')" 
            class="bg-red-50 hover:bg-red-100 dark:bg-emerald-950/20 dark:hover:bg-emerald-900/30 text-brand dark:text-dark-brand px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer"
          >
            + Team hinzufügen
          </button>
        </div>

        <!-- Teams List Cards -->
        <div class="space-y-4">
          <div v-for="team in teams" :key="team.id" class="p-4 bg-gray-50 dark:bg-black border border-gray-250 dark:border-teal-950 rounded-xl space-y-2">
            <div class="flex items-center justify-between">
              <h4 class="font-bold text-sm text-gray-900 dark:text-white">{{ team.name }}</h4>
              <div class="space-x-3 text-xs">
                <button @click="emit('startEditTeam', team)" class="text-brand dark:text-dark-brand hover:underline cursor-pointer font-bold">Bearbeiten</button>
                <button @click="emit('deleteTeam', team.id)" class="text-red-500 hover:underline cursor-pointer font-bold">Löschen</button>
              </div>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <span v-if="team.members.length === 0" class="text-[10px] text-gray-400">Keine Mitglieder konfiguriert.</span>
              <span 
                v-else
                v-for="memId in team.members" 
                :key="memId"
                class="bg-gray-200 dark:bg-dark-surface text-gray-600 dark:text-gray-300 text-[10px] font-semibold px-2 py-0.5 rounded border border-gray-300 dark:border-teal-950/65"
              >
                {{ getUserName(memId) }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
