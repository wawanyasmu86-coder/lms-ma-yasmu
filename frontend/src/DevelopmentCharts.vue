<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import Chart from 'chart.js/auto';
import { currentMastery } from './assessment.js';

const props = defineProps({rows:{type:Array,required:true}});
const tpCanvas = ref(null);
const semesterCanvas = ref(null);
const masteryCanvas = ref(null);
const indicatorCanvas = ref(null);
let charts = [];
const mean = values => values.length ? Math.round(values.reduce((a,b)=>a+b,0)/values.length*10)/10 : null;
const statusOrder = ['tuntas','belum_tuntas','belum_dinilai'];
function draw() {
    for (const chart of charts) chart.destroy();
    charts = [];
    if (!props.rows.length || !tpCanvas.value) return;
    const tps = new Map();
    const semesters = new Map();
    for (const row of [...props.rows].reverse().filter(row=>['formatif','sumatif'].includes(row.type))) {
        const semesterLabel = row.semester === null || row.semester === undefined || row.semester === ''
            ? 'Semester belum dicatat' : 'Semester ' + row.semester;
        const semester = (row.school_year ? row.school_year+' · ' : '') + semesterLabel;
        if (!semesters.has(semester)) semesters.set(semester,{formatif:[],sumatif:[]});
        if (row.result.status !== 'belum_dinilai') semesters.get(semester)[row.type].push(row.result.percent);
        for (const tp of row.result.objectives) {
            if (!tps.has(tp.id)) tps.set(tp.id,{code:tp.code,formatif:[],sumatif:[]});
            if (tp.status !== 'belum_dinilai') tps.get(tp.id)[row.type].push(tp.percent);
        }
    }
    const dataset = (label,data,color) => ({label,data,backgroundColor:color,borderColor:color,spanGaps:true});
    const colors = ['#29715b','#c18c32'];
    const series = map => ['formatif','sumatif'].map((type,i)=>dataset(type==='formatif'?'Formatif':'Sumatif',
        [...map.values()].map(group=>mean(group[type])),colors[i]));
    const options = {responsive:true,maintainAspectRatio:false,scales:{y:{min:0,max:100}}};
    charts.push(new Chart(tpCanvas.value,{type:'bar',data:{labels:[...tps.values()].map(tp=>tp.code),datasets:series(tps)},options}));
    charts.push(new Chart(semesterCanvas.value,{type:'line',data:{labels:[...semesters.keys()],datasets:series(semesters)},options}));
    const mastery = currentMastery(props.rows);
    const counts = statusOrder.map(status=>mastery.filter(tp=>tp.status===status).length);
    charts.push(new Chart(masteryCanvas.value,{type:'doughnut',data:{labels:['Tuntas','Belum Tuntas','Belum Dinilai'],
        datasets:[{data:counts,backgroundColor:['#29715b','#c18c32','#9ba8a5']}]},options:{responsive:true,maintainAspectRatio:false}}));
    const indicators = mastery.flatMap(tp=>tp.indicators || []);
    charts.push(new Chart(indicatorCanvas.value,{type:'bar',data:{labels:['Tuntas','Belum Tuntas','Belum Dinilai'],
        datasets:[dataset('IKTP',statusOrder.map(status=>indicators.filter(i=>i.status===status).length),'#29715b')]},
        options:{responsive:true,maintainAspectRatio:false,scales:{y:{beginAtZero:true,ticks:{precision:0}}}}}));

}
onMounted(draw);
watch(()=>props.rows,draw,{flush:'post'});
onBeforeUnmount(()=>charts.forEach(chart=>chart.destroy()));
</script>

<template>
  <p v-if="!rows.length" class="text-sm">Belum ada hasil asesmen pada pilihan ini.</p>
  <div v-else class="grid gap-3 lg:grid-cols-2">
    <section class="panel min-w-0"><h3 class="mb-2 font-bold">Nilai formatif dan sumatif per TP</h3><div class="h-64"><canvas ref="tpCanvas" role="img" aria-label="Rata-rata nilai formatif dan sumatif per TP"></canvas></div></section>
    <section class="panel min-w-0"><h3 class="mb-2 font-bold">Perkembangan per semester</h3><div class="h-64"><canvas ref="semesterCanvas" role="img" aria-label="Grafik perkembangan per semester"></canvas></div></section>
    <section class="panel min-w-0"><h3 class="mb-2 font-bold">Ketuntasan TP setelah sumatif dan remedial</h3><div class="h-64"><canvas ref="masteryCanvas" role="img" aria-label="Perbandingan ketuntasan TP"></canvas></div></section>
    <section class="panel min-w-0"><h3 class="mb-2 font-bold">Ketuntasan IKTP</h3><div class="h-64"><canvas ref="indicatorCanvas" role="img" aria-label="Jumlah IKTP menurut status"></canvas></div></section>
  </div>
</template>
