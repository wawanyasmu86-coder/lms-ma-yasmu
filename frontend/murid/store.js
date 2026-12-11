import { defineStore } from 'pinia';
import { Capacitor } from '@capacitor/core';
import { Network } from '@capacitor/network';
import { App } from '@capacitor/app';
import { classifyFailure, normalizeOrigin, project, tables } from './protocol.js';
import * as db from './database.js';

const empty = () => Object.fromEntries(tables.map(t=>[t,[]]));
async function request(origin,path,{method='GET',token,data,timeout=3500}={}) {
    const response = await db.native.jsonRequest({
        url:normalizeOrigin(origin) + '/api/' + path, method, data, token, timeout,
    });
    if (response.status < 200 || response.status >= 300) {
        const detail = Object.values(response.data?.errors || {}).flat().join(' ');
        const error = new Error(detail || response.data?.message || 'Server menolak permintaan (' + response.status + ').');
        error.status = response.status;
        throw error;
    }
    return response.data;
}

export const useStudent = defineStore('student', {
    state:()=>({
        ready:false, meta:{}, snapshot:empty(), queue:[], files:{}, discovery:[], previewGrade:10,
        connected:false, reachable:false, running:false, maintaining:false, state:'offline', error:'', mediaErrors:0, newMessages:0,
    }),
    getters:{
        student:state=>state.meta.student || null,
        view(state) {
            const content = !state.meta.snapshot
                ? {...state.snapshot,...db.builtIn(state.meta.student?.grade || state.previewGrade)} : state.snapshot;
            return project(content,state.queue,state.meta.student);
        },
        pending:state=>state.queue.filter(row=>['PENDING','WAITING','SYNCING'].includes(row.status)).length,
        failed:state=>state.queue.filter(row=>row.status==='FAILED').length,
        unread:state=>state.snapshot.notifications.filter(row=>!row.read).length,
        percent() {
            return this.view.materials.length
                ? Math.round(100 * this.view.materials.filter(m=>this.view.learning_progress.some(p=>p.material_id===m.id && p.percent===100)).length/this.view.materials.length)
                : 0;
        },
    },
    actions:{
        async init() {
            await db.initialize();
            await this.refresh();
            this.connected = (await db.native.wifi()).connected;
            this.ready = true;
            Network.addListener('networkStatusChange',()=>{ void this.checkConnection(); });
            App.addListener('appStateChange',({isActive})=>{ if (isActive) void this.checkConnection(); });
            setInterval(()=>{ if (!document.hidden) void this.checkConnection(); },30000);
            void this.sync();
        },
        async checkConnection() {
            try {
                this.connected = (await db.native.wifi()).connected;
                if (!this.connected) {
                    this.reachable = false;
                    if (!this.running) this.state = this.pending ? 'waiting' : 'offline';
                    return;
                }
                await this.sync();
            } catch (error) { this.error = error.message; }
        },
        async refresh() {
            this.meta = await db.settings();
            this.snapshot = Object.fromEntries(await Promise.all(tables.map(async t=>[t,await db.readTable(t)])));
            this.queue = await db.readQueue();
            const items = this.snapshot.media.map(({sha256,mime})=>({sha256,mime}));
            this.files = items.length ? (await db.native.availableMedia({items})).paths : {};
        },
        async find() {
            this.connected = (await db.native.wifi()).connected;
            if (!this.connected) throw new Error('Hubungkan perangkat ke Wi-Fi sekolah.');
            this.discovery = (await db.native.discover({school:this.meta.school || ''})).servers;
            return this.discovery;
        },
        async activateOffline(bundle) {
            if (this.running || this.maintaining) throw new Error('Tunggu proses yang sedang berjalan.');
            const student = bundle?.student;
            if (bundle?.format !== 'akidah-aktivasi-v1' || !/^[a-f0-9-]{36}$/i.test(bundle.school)
                || !/^[a-f0-9]{64}$/.test(bundle.proof) || !Number.isSafeInteger(student?.id) || student.id < 1
                || !Number.isSafeInteger(student.classroom_id) || student.classroom_id < 1
                || ![10,11,12].includes(Number(student.grade)) || typeof student.nis !== 'string' || !student.nis.trim()
                || typeof student.name !== 'string' || !student.name.trim() || typeof student.classroom !== 'string') {
                throw new Error('Berkas aktivasi siswa tidak valid.');
            }
            if (this.student && (this.meta.school !== bundle.school || Number(this.student.id) !== student.id)) {
                throw new Error('Perangkat sudah menyimpan data akun lain.');
            }
            this.maintaining = true;
            try {
                await db.saveSettings({school:bundle.school,student,activation_proof:bundle.proof,transfer_only:true});
                await this.refresh();
                this.reachable=false;
                this.state='offline';
            } finally { this.maintaining=false; }
        },
        async login(origin, nis, password) {
            this.connected = (await db.native.wifi()).connected;
            if (!this.connected) throw new Error('Hubungkan perangkat ke Wi-Fi sekolah.');
            if (this.running || this.maintaining) return;
            this.maintaining = true;
            try {
                origin = normalizeOrigin(origin);
                const health = await request(origin,'health');
                if (health.protocol !== 1 || (this.meta.school && this.meta.school !== health.school)) {
                    throw new Error('Server ini berbeda dari server yang tersimpan.');
                }
                const paired = await request(origin,'student/login',{method:'POST',data:{nis:nis.trim(),password,student_id:this.student?.id}});
                if (paired.school !== health.school || (this.student && String(this.student.id) !== String(paired.student.id))) {
                    throw new Error('Akun berasal dari siswa atau server yang berbeda.');
                }
                await db.pairSettings({origin,school:paired.school,token:paired.token,student:paired.student,
                    generation:paired.generation,transfer_only:false},Boolean(this.meta.student && this.meta.generation !== paired.generation));
                await this.refresh();
            } finally { this.maintaining = false; }
            await this.sync();
        },
        async queueEvent(kind, payload) {
            if (!this.student) throw new Error('Masuk dengan akun siswa untuk menyimpan aktivitas.');
            if (this.maintaining) throw new Error('Tunggu hingga pemeliharaan data selesai.');
            await db.enqueue(kind,payload);
            this.queue = await db.readQueue();
            if (!this.running) this.state = 'waiting';
        },
        async finishAssessment(assessmentId,answers) {
            if (!this.student || this.maintaining) throw new Error('Akun murid belum siap.');
            const id=await db.finishDraft(assessmentId,answers,new Date().toISOString());
            this.queue=await db.readQueue();
            this.snapshot.assessment_drafts=await db.readTable('assessment_drafts');
            if (!this.running) this.state='waiting';
            return id;
        },
        async serverOrigin() {
            const stored = this.meta.origin;
            if (stored) {
                try {
                    const health = await request(stored,'health',{timeout:1800});
                    if (health.protocol === 1 && health.school === this.meta.school) return stored;
                } catch { /* Coba penemuan UDP setelah alamat lama gagal. */ }
                // Jangan beralih dari HTTPS ke HTTP.
                if (stored.startsWith('https:')) return null;
            }
            for (const candidate of await this.find()) {
                try {
                    const health = await request(candidate.url,'health',{timeout:1800});
                    if (health.protocol === 1 && health.school === this.meta.school) {
                        const origin = normalizeOrigin(candidate.url);
                        await db.saveSettings({origin});
                        return origin;
                    }
                } catch { /* Kandidat lain mungkin dapat dijangkau. */ }
            }
            return null;
        },
        async updateAddress(origin) {
            if (this.running || this.maintaining) throw new Error('Tunggu proses yang sedang berjalan.');
            this.maintaining = true;
            try {
                origin = normalizeOrigin(origin);
                const health = await request(origin,'health');
                if (health.protocol !== 1 || health.school !== this.meta.school) throw new Error('Identitas server berbeda.');
                await db.saveSettings({origin});
                await this.refresh();
            } finally { this.maintaining = false; }
            await this.sync();
        },
        async sync() {
            if (!this.ready || this.running || this.maintaining || !this.connected || !this.meta.token || this.meta.transfer_only) return;
            this.running = true;
            this.error = '';
            this.state = 'syncing';
            try {
                const origin = await this.serverOrigin();
                this.reachable = Boolean(origin);
                if (!origin) {
                    this.state = this.pending ? 'waiting' : 'offline';
                    return;
                }
                const options = {token:this.meta.token};
                let stopped = false;
                for (const row of await db.readQueue()) {
                    if (!['PENDING','WAITING'].includes(row.status)) continue;
                    if (row.next_at > Date.now()) break;
                    const attempts = row.attempts + 1;
                    await db.mark(row,'SYNCING',0,null,attempts);
                    try {
                        const result = await request(origin,'sync/upload',{...options,method:'POST',
                            data:{id:row.id,kind:row.kind,payload:row.payload}});
                        if (result?.id !== row.id || result.accepted !== true) throw new Error('Konfirmasi server tidak cocok.');
                        await db.mark(row,'SUCCESS',0,null,attempts);
                    } catch (error) {
                        const failure = classifyFailure(error,attempts);
                        await db.mark(row,failure.status,failure.next_at,error.message || 'Koneksi terputus.',attempts);
                        if (failure.reconnect) this.error = 'Akses perangkat perlu diperbarui. Masuk ulang dengan NIS dan kata sandi.';
                        if (failure.stop) { stopped = true; break; }
                    }
                }
                if (stopped) {
                    this.state = 'waiting';
                    return;
                }
                const accepted = (await db.readQueue()).filter(r=>r.status==='SUCCESS' && !r.reconciled).map(r=>r.id);
                const result = await request(origin,'sync/download',{...options,timeout:12000});
                if (result?.protocol !== 1 || String(result.data?.students?.[0]?.id) !== String(this.student.id)) {
                    throw new Error('Data server bukan milik akun ini.');
                }
                this.newMessages += await db.storeSnapshot(result.data,accepted,new Date().toISOString());
                await db.saveSettings({student:result.data.students[0]});
                const media = result.data.media;
                this.mediaErrors = 0;
                for (const row of media) {
                    try {
                        const saved = await db.native.downloadMedia({origin,token:options.token,id:row.id,
                            hash:row.sha256,mime:row.mime,bytes:String(row.bytes)});
                        this.files[row.sha256] = saved.path;
                    } catch { this.mediaErrors++; }
                }
                this.state = this.mediaErrors ? 'failed' : 'success';
                if (this.mediaErrors) this.error = this.mediaErrors + ' berkas media belum tersimpan.';
            } catch (error) {
                this.state = 'failed';
                this.error = error.message || 'Sinkronisasi terputus.';
                if (error.status === 401 || error.status === 403) this.error = 'Akses perangkat perlu diperbarui. Masuk ulang dengan NIS dan kata sandi.';
            } finally {
                try {
                    await this.refresh();
                    if (this.failed && this.state === 'success') this.state = 'failed';
                    if (this.pending && this.state === 'success') this.state = 'waiting';
                    if (!this.connected && this.state !== 'failed') this.state = this.pending ? 'waiting' : 'offline';
                } catch (error) {
                    this.state = 'failed';
                    this.error = error.message;
                } finally { this.running = false; }
            }
        },
        async retry() {
            if (this.running || this.maintaining) return;
            await db.retryFailed();
            await this.refresh();
            await this.sync();
        },
        async acknowledge(message) {
            const row = this.snapshot.notifications.find(item=>item.id===message.id);
            if (row && !row.read) {
                await db.acknowledge(row);
                this.snapshot.notifications = await db.readTable('notifications');
            }
        },
        async backup() {
            if (this.running || this.maintaining) throw new Error('Tunggu proses yang sedang berjalan.');
            this.maintaining = true;
            try { return await db.backup(); }
            finally { this.maintaining = false; }
        },
        async restore(data) {
            if (this.running || this.maintaining) throw new Error('Tunggu proses yang sedang berjalan.');
            this.maintaining = true;
            try {
                if (data?.schema === 'yasmu-akidah-v1') await db.importLegacy(data);
                else await db.restore(data);
                await this.refresh();
            }
            finally { this.maintaining = false; }
        },
        mediaUrl(row) { return this.files[row.sha256] ? Capacitor.convertFileSrc(this.files[row.sha256]) : null; },
    },
});
