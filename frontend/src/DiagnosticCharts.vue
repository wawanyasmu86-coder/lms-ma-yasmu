<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import Chart from 'chart.js/auto';

const props = defineProps({result:{type:Object,required:true}});
const radar = ref(null);
const bars = ref(null);
let charts = [];
function draw() {
    charts.forEach(chart=>chart.destroy());
    const indicators = props.result.indicators || [];
    const shortLabels = indicators.map((_,i)=>'IKTP '+(i+1));
    const labels = props.result.objectives.map(tp=>tp.code);
    const dataset = data=>({label:'Persentase',data,borderColor:'#29715b',backgroundColor:'#29715b66'});
    charts = [
        new Chart(radar.value,{type:'radar',data:{labels:shortLabels,datasets:[dataset(indicators.map(i=>i.percent))]},
            options:{maintainAspectRatio:false,scales:{r:{min:0,max:100}}}}),
        new Chart(bars.value,{type:'bar',data:{labels,datasets:[dataset(props.result.objectives.map(tp=>tp.percent))]},
            options:{maintainAspectRatio:false,scales:{y:{min:0,max:100}}}}),
    ];
}
onMounted(draw);
watch(()=>props.result,draw,{flush:'post'});
onBeforeUnmount(()=>charts.forEach(chart=>chart.destroy()));
</script>

<template>
  <div class="grid gap-3 md:grid-cols-2">
    <div class="h-60"><canvas ref="radar" aria-label="Radar penguasaan indikator" role="img"></canvas></div>
    <div class="h-60"><canvas ref="bars" aria-label="Batang penguasaan tujuan pembelajaran" role="img"></canvas></div>
  </div>
</template>
