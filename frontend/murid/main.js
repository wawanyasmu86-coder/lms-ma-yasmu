import { createApp } from 'vue';
import { createPinia } from 'pinia';
import Murid from './Murid.vue';
import '../src/ui.css';

createApp(Murid).use(createPinia()).mount('#app');
