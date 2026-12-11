import { createApp } from 'vue';
import { createPinia } from 'pinia';
import Guru from './Guru.vue';
import '../src/ui.css';

createApp(Guru).use(createPinia()).mount('#app');
