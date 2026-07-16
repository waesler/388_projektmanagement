<script setup>
defineProps({
  show: Boolean,
  userForm: Object
})

const emit = defineEmits(['close', 'submit'])
</script>

<template>
  <div v-if="show" class="fixed inset-0 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 z-50 animate-in">
    <div class="bg-white dark:bg-dark-surface rounded-xl w-full max-w-md overflow-hidden flex flex-col shadow-2xl">
      <header class="bg-gray-50 dark:bg-black/55 border-b border-gray-200 dark:border-teal-950 px-5 py-4 flex items-center justify-between">
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">
          {{ userForm.id ? 'Benutzerdaten bearbeiten' : 'Neuen Benutzer anlegen' }}
        </h3>
        <button @click="emit('close')" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
      </header>
      
      <form @submit.prevent="emit('submit')" class="p-5 space-y-4">
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Anzeigename</label>
          <input 
            v-model="userForm.name" 
            type="text" 
            required
            placeholder="z.B. Sabine"
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">E-Mail Adresse</label>
          <input 
            v-model="userForm.email" 
            type="email" 
            required
            placeholder="sabine@company.com"
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-550 uppercase tracking-wider mb-1.5">Passwort</label>
          <input 
            v-model="userForm.password" 
            type="password" 
            :required="!userForm.id"
            placeholder="••••••••"
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          />
          <p v-if="userForm.id" class="text-[10px] text-gray-400 mt-1 select-none">Leer lassen, um das Passwort nicht zu ändern.</p>
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Zugriffsrolle</label>
          <select 
            v-model="userForm.role"
            class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
          >
            <option value="admin">Administrator (Vollzugriff)</option>
            <option value="user">Benutzer (Standardzugriff)</option>
            <option value="viewer">Betrachter (Schreibgeschützt)</option>
          </select>
        </div>
        
        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100 dark:border-teal-950/60">
          <button type="button" @click="emit('close')" class="bg-white dark:bg-black text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-teal-950 px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Abbrechen</button>
          <button type="submit" class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Speichern</button>
        </div>
      </form>
    </div>
  </div>
</template>
