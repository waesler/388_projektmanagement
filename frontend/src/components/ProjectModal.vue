<script setup>
const props = defineProps({
  show: Boolean,
  projects: Array,
  newProjectCustNum: String,
  newProjectName: String,
  newProjectParent: String
})

const emit = defineEmits([
  'close', 
  'submit', 
  'update:newProjectCustNum', 
  'update:newProjectName', 
  'update:newProjectParent'
])
</script>

<template>
  <div v-if="show" class="fixed inset-0 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 z-50">
    <div class="bg-white dark:bg-dark-surface rounded-xl w-full max-w-md overflow-hidden flex flex-col shadow-2xl animate-in">
      <header class="bg-gray-50 dark:bg-black/55 border-b border-gray-200 dark:border-teal-950 px-5 py-3.5 flex items-center justify-between">
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Projektordner erstellen</h3>
        <button @click="emit('close')" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
      </header>
      
      <div class="p-5 space-y-4">
        <div v-if="!newProjectParent">
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Kundennummer (max. 6 Ziffern)</label>
          <input 
            :value="newProjectCustNum" 
            @input="emit('update:newProjectCustNum', $event.target.value)"
            type="text" 
            maxlength="6"
            :required="!newProjectParent"
            placeholder="z.B. 123456"
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Projektname</label>
          <input 
            :value="newProjectName" 
            @input="emit('update:newProjectName', $event.target.value)"
            type="text" 
            required
            placeholder="z.B. ERP-System"
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5">Elternordner (Optional für Unterordner)</label>
          <select 
            :value="newProjectParent"
            @change="emit('update:newProjectParent', $event.target.value)"
            class="w-full border border-gray-300 dark:border-teal-950 bg-white dark:bg-black rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden cursor-pointer"
          >
            <option value="">Kein (Hauptprojekt erstellen)</option>
            <option v-for="proj in projects" :key="proj" :value="proj">{{ proj }}</option>
          </select>
        </div>
        
        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100 dark:border-teal-950/60">
          <button type="button" @click="emit('close')" class="bg-white dark:bg-black text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-teal-950 px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Abbrechen</button>
          <button @click="emit('submit')" class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Ordner erstellen</button>
        </div>
      </div>
    </div>
  </div>
</template>
