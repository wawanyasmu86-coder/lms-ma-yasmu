<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#143e33">
    <meta name="description" content="Portal materi dan asesmen siswa MA Al-Musaa’adah.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Ruang Siswa · Akidah Akhlak MA</title>
    <link rel="icon" href="{{ asset('images/logo-ma.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('student/pwa-icon-192.png') }}">
    <link rel="manifest" href="{{ asset('manifest-siswa.webmanifest') }}">
    <link rel="stylesheet" href="{{ asset('student/portal.css?v=20261213-2') }}">
    <link rel="stylesheet" href="{{ asset('arab/arab.css?v=20261211-1') }}">
    <script defer src="{{ asset('arab/arab.js?v=20261211-1') }}"></script>
    <link rel="stylesheet" href="{{ asset('student/schedule.css?v=20261115-1') }}">
    <script defer src="{{ asset('student/pwa.js') }}"></script>
    @if($screen === 'assessment')
        <script defer src="{{ asset('student/portal.js') }}"></script>
    @endif
    @if(isset($student))
        <script defer src="{{ asset('student/schedule-reminders.js?v=20261115-1') }}"></script>
        @if($screen === 'attendance')<script defer src="{{ asset('student/attendance.js?v=20261115-1') }}"></script>@endif
        <script>
            document.addEventListener('DOMContentLoaded',()=>{const badge=document.getElementById('assessment-notification');let signature=badge?.dataset.signature||'';const url=@json(route('student.assessment.notifications'));
                const chatBadge=document.getElementById('chat-unread');let chatCount=Number(chatBadge?.textContent||0);const isHome=@json($screen==='home');
                window.setInterval(async()=>{if(document.hidden)return;try{const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});
                    if(!response.ok)return;const result=await response.json();if(badge)badge.textContent=result.count||'';
                    const nextChatCount=Number(result.messages||0);if(chatBadge)chatBadge.textContent=nextChatCount||'';
                    if(isHome&&nextChatCount>chatCount){window.location.reload();return;}chatCount=nextChatCount;
                    if(isHome&&signature&&result.signature!==signature){window.location.reload();return;}signature=result.signature;
                }catch(_){/* Polling retries on the next interval. */}},15000);});
        </script>
    @endif
    @if($screen === 'chat')
        <script defer src="{{ asset('student/chat.js?v=20261115-4') }}"></script>
    @endif
</head>
<body>
<header class="student-app-header">
    <img src="{{ asset('images/logo-ma.png') }}" width="56" height="56" alt="">
    <div><span>MA Al-Musaa’adah</span><strong>Akidah Akhlak · Ruang Siswa</strong></div>
</header>
<main @class(['student-main'=>$screen==='home'])>
@if(isset($student))
    <div class="portal-account{{ $screen === 'home' ? ' portal-account-home' : '' }}">
        @if($screen === 'home')
            <div class="student-home-profile">
                @if($student->user->photo_path)
                    <img class="student-home-photo" src="{{ route('student.photo',['v'=>$student->user->updated_at?->timestamp]) }}" alt="Foto profil {{ $student->user->name }}" width="104" height="104">
                @else
                    <span class="student-home-photo student-home-photo-placeholder" aria-label="Belum ada foto profil">{{ mb_strtoupper(mb_substr($student->user->name,0,1)) }}</span>
                @endif
                <strong class="student-home-name">{{ $student->user->name }}</strong>
                <span class="student-home-class">{{ $student->classroom->name }}</span>
            </div>
        @else
            <span>{{ $student->user->name }} · {{ $student->classroom->name }}</span>
        @endif
        <form method="post" action="{{ route('student.logout') }}">@csrf<button>Keluar</button></form>
    </div>
    <nav class="portal-nav" aria-label="Navigasi utama siswa">
        <a href="{{ route('student.web') }}" @class(['is-active'=>$screen==='home']) aria-current="{{ $screen==='home'?'page':'false' }}">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg></span><span class="nav-label">Beranda</span>
            <span class="nav-badge" id="assessment-notification" data-signature="{{ $unreadSignature }}" role="status" aria-live="polite">{{ $unreadCount ?: '' }}</span>
        </a>
        <a href="{{ route('student.schedule') }}" @class(['is-active'=>$screen==='schedule']) aria-current="{{ $screen==='schedule'?'page':'false' }}">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 15H5V9h14v10ZM7 11h4v4H7z"/></svg></span><span class="nav-label">Jadwal</span><span class="nav-badge" id="schedule-notification" role="status" aria-live="polite"></span>
        </a>
        <a href="{{ route('student.attendance') }}" @class(['is-active'=>$screen==='attendance']) aria-current="{{ $screen==='attendance'?'page':'false' }}">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M19 3h-1V1h-2v2H8V1H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm0 16H5V8h14v11Zm-8.7-2.6-3-3 1.4-1.4 1.6 1.6 4-4 1.4 1.4-5.4 5.4Z"/></svg></span><span class="nav-label">Presensi</span>
        </a>
        <a href="{{ route('student.web',['section'=>'materi']) }}#materi" @class(['is-active'=>$screen==='material']) aria-current="{{ $screen==='material'?'page':'false' }}">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M4 3h13a2 2 0 0 1 2 2v15H6a3 3 0 0 1-3-3V5a2 2 0 0 1 1-2Zm2 3v2h10V6H6Zm0 4v2h10v-2H6Zm0 4v2h7v-2H6Zm14-7h2v14H7v-2h13V7Z"/></svg></span><span class="nav-label">Materi</span>
        </a>
        <a href="{{ route('student.chat') }}" @class(['is-active'=>$screen==='chat']) aria-current="{{ $screen==='chat'?'page':'false' }}">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2h-9l-6 4v-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm2 5v2h12V8H6Zm0 4v2h8v-2H6Z"/></svg></span><span class="nav-label">Chat</span>
            <span class="nav-badge" id="chat-unread" role="status" aria-live="polite">{{ $unreadChatCount ?: '' }}</span>
        </a>
        <a href="{{ route('student.web',['section'=>'profile']) }}#profile" aria-label="Profil siswa">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg></span><span class="nav-label">Profil</span>
        </a>
    </nav>
@endif
@if($errors->any())
    <p class="notice" role="alert">{{ $errors->first() }}</p>
@endif

@if($screen === 'login')
    <section class="card login">
        <h1>Masuk sebagai siswa</h1>
        <button id="pwa-install" type="button" hidden>Pasang aplikasi</button>
        <form method="post" action="{{ route('student.login') }}">
            @csrf
            <label>NIS <input name="nis" value="{{ old('nis') }}" required maxlength="40" autocomplete="username"></label>
            <label>Kata sandi <input name="password" type="password" required maxlength="72" autocomplete="current-password"></label>
            <button>Masuk</button>
        </form>
        <p><a href="{{ url('/') }}">Buka Ruang Guru</a></p>
    </section>
@elseif($screen === 'teacher')
    <section class="card"><h1>Sesi guru sedang aktif</h1><p>Untuk menguji akun siswa, buka Portal Siswa di jendela privat.</p>
    <a href="{{ url('/') }}">Kembali ke Ruang Guru</a></section>
@elseif($screen === 'schedule')
    <h1>Jadwal Belajar</h1>
    <nav class="schedule-view-tabs" aria-label="Pilihan rentang jadwal"><a href="{{ route('student.schedule',['view'=>'day']) }}" @class(['is-active'=>$scheduleView==='day'])>Hari ini</a><a href="{{ route('student.schedule',['view'=>'week']) }}" @class(['is-active'=>$scheduleView==='week'])>Minggu ini</a><a href="{{ route('student.schedule',['view'=>'month']) }}" @class(['is-active'=>$scheduleView==='month'])>Bulan ini</a></nav>
    <p>Pengingat 30 dan 10 menit sebelum kelas tampil saat Portal Siswa sedang terbuka.</p>
    @if(!empty($weeklyTimetable))
        <details class="card weekly-timetable" open><summary><strong>Jadwal pelajaran mingguan · Kelas {{ $weeklyTimetable['label'] }}</strong> <span class="text-muted">TP {{ $weeklyTimetable['year'] }}</span></summary>
            <div class="weekly-timetable-scroll"><table><thead><tr><th>Jam</th>@foreach($weeklyTimetable['days'] as $dayName)<th>{{ $dayName }}</th>@endforeach</tr></thead><tbody>
                <tr class="is-opening"><td>07.00–07.30</td>@foreach($weeklyTimetable['days'] as $dayNumber => $dayName)<td>{{ $weeklyTimetable['opening'][$dayNumber] ?? '' }}</td>@endforeach</tr>
                @foreach($weeklyTimetable['rows'] as $row)
                    @if(!empty($row['break']))<tr class="is-break"><td>{{ $row['time'] }}</td><td colspan="{{ count($weeklyTimetable['days']) }}">Istirahat</td></tr>
                    @else<tr><td>{{ $row['time'] }}</td>@foreach($row['cells'] as $cell)<td>@if($cell)<b>{{ $cell['code'] }}</b>@if($cell['subject'])<small>{{ $cell['subject'] }}</small>@endif @endif</td>@endforeach</tr>@endif
                @endforeach
            </tbody></table></div>
        </details>
    @endif
    @forelse($studentSchedules as $item)
        <article class="card schedule-card"><div class="schedule-card-heading"><div><span class="schedule-day">{{ $item['day'] }} · {{ \Carbon\CarbonImmutable::parse($item['date'])->format('d/m/Y') }}</span><h2>{{ $item['subject'] }}</h2></div><span class="schedule-time">{{ $item['start_time'] }}–{{ $item['end_time'] }}</span></div>
            <p><strong>Guru:</strong> {{ $item['teacher'] }} @if($item['room']) · <strong>Ruang:</strong> {{ $item['room'] }} @endif</p>
            @if($item['material'])<p><strong>Materi:</strong> {{ $item['material'] }}</p>@endif
            @if($item['topic'])<p>{{ $item['topic'] }}</p>@endif
            <p class="text-muted">Status: {{ ['upcoming'=>'Akan datang','in_progress'=>'Berlangsung','completed'=>'Selesai','cancelled'=>'Dibatalkan'][$item['meeting_status']] ?? 'Akan datang' }}</p>
            @if($item['status']==='scheduled' && !$item['attendance'])<a class="button-link" href="{{ route('student.attendance') }}">Buka presensi</a>@elseif($item['attendance'])<p class="attendance-status">Presensi: {{ ['present'=>'Hadir','permission'=>'Izin','sick'=>'Sakit'][$item['attendance']['status']] ?? 'Tercatat' }}</p>@endif
        </article>
    @empty
        <section class="card empty-state"><h2>Belum ada jadwal minggu ini</h2><p>Jadwal akan tampil setelah guru menerbitkannya untuk kelasmu.</p></section>
    @endforelse
    <p class="text-muted">Pengingat berjalan saat aplikasi terbuka. Jika diizinkan, browser juga menampilkan notifikasi ketika aplikasi berada di latar depan.</p>
@elseif($screen === 'attendance')
    <h1>Presensi</h1>
    <p>Presensi tersedia mulai 15 menit sebelum jadwal sampai 15 menit setelah waktu mulai. Waktu resmi ditentukan server.</p>
    <div id="attendance-feedback" class="notice" role="status" hidden></div>
    @forelse($studentSchedules as $item)
        @php($startAt = \Carbon\CarbonImmutable::parse($item['date'].' '.$item['start_time'],'Asia/Jakarta'))
        @php($openAt = $startAt->subMinutes(15))
        @php($closeAt = $startAt->addMinutes(15))
        <article class="card schedule-card attendance-card" data-attendance-card data-schedule-id="{{ $item['id'] }}" data-open-at="{{ $openAt->toIso8601String() }}" data-close-at="{{ $closeAt->toIso8601String() }}" data-start-at="{{ $startAt->toIso8601String() }}">
            <div class="schedule-card-heading"><div><span class="schedule-day">{{ $item['day'] }} · {{ \Carbon\CarbonImmutable::parse($item['date'])->format('d/m/Y') }}</span><h2>{{ $item['subject'] }}</h2></div><span class="schedule-time">{{ $item['start_time'] }}–{{ $item['end_time'] }}</span></div>
            <p>{{ $item['teacher'] }}@if($item['material']) · {{ $item['material'] }}@endif</p>
            <div class="attendance-window-state" data-window-state role="status">
                @if($item['status']==='cancelled')<span class="attendance-locked">Jadwal dibatalkan</span>
                @elseif($item['attendance'])<span class="attendance-saved">Presensi tersimpan · {{ ['present'=>'Hadir','permission'=>'Izin','sick'=>'Sakit'][$item['attendance']['status']] ?? 'Tercatat' }} @if($item['attendance']['checked_in_at']) · {{ \Carbon\Carbon::parse($item['attendance']['checked_in_at'])->timezone('Asia/Jakarta')->format('H:i') }} WIB @endif</span>
                @elseif($item['attendance_window']==='open')<span class="attendance-open">🟢 Presensi Sedang Dibuka · <span data-countdown>Tersedia</span></span>
                @elseif($item['attendance_window']==='not_open')<span class="attendance-locked">Presensi belum dibuka</span>
                @else<span class="attendance-locked">Masa presensi telah berakhir</span>@endif
            </div>
            @if($item['status']==='scheduled' && !$item['attendance'])
                <form class="attendance-form form-grid" method="post" enctype="multipart/form-data" action="{{ route('student.attendance.submit',$item['id']) }}" data-submit-url="{{ route('student.attendance.submit',$item['id'],false) }}">
                    @csrf
                    <label>Status kehadiran<select name="status" data-attendance-status required><option value="present">Hadir</option><option value="permission">Izin</option><option value="sick">Sakit</option></select></label>
                    <label data-reason-field hidden>Alasan atau keterangan<textarea name="reason" maxlength="1000" placeholder="Jelaskan alasan izin atau keterangan sakit"></textarea></label>
                    <label data-proof-field hidden>Bukti JPG, JPEG, PNG, atau PDF · maksimal 2 MB<input type="file" name="proof" accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" data-proof-input></label>
                    <button type="button" class="btn-location" data-location>Tambahkan lokasi perangkat (opsional)</button>
                    <input type="hidden" name="latitude"><input type="hidden" name="longitude">
                    <button type="submit" class="button-link attendance-submit" disabled>Klik Hadir</button>
                </form>
            @endif
        </article>
    @empty
        <section class="card empty-state"><h2>Tidak ada jadwal untuk presensi</h2><p>Periksa kembali nanti atau hubungi guru kelasmu.</p></section>
    @endforelse
@elseif($screen === 'home')
    @php($newAssessmentCount = $assessments->where('status','new')->count())
    <section class="student-home-welcome">
        <div class="student-home-welcome-copy"><p class="student-home-eyebrow">Halo, {{ explode(' ',$student->user->name)[0] }}</p><h1>Siap belajar hari ini?</h1><p class="portal-tagline">“Membacalah di sana kita akan menemukan isi dunia”</p></div>
    </section>
    @if(($courses ?? collect())->isNotEmpty())
    <section class="student-courses" aria-labelledby="student-courses-title">
        <h2 id="student-courses-title">Mapel saya</h2>
        <div class="student-course-grid">
            @foreach($courses as $course)
                <a class="student-course-card" href="{{ route('student.course',$course['id']) }}">
                    <strong>{{ $course['subject'] }}</strong>
                    <small>{{ $course['teacher'] }}</small>
                    <span class="student-course-progress" role="img" aria-label="Ketuntasan TP {{ $course['progress'] }} persen"><span style="width:{{ $course['progress'] }}%"></span></span>
                    <small>{{ $course['progress'] }}% {{ $course['self_paced'] ? 'pekan' : 'TP' }} tuntas · {{ $course['materials'] }} materi terbuka</small>
                    @if($course['pending_tasks'] || $course['new_assessments'])
                        <span class="student-course-todo">{{ collect([$course['pending_tasks'] ? $course['pending_tasks'].' tugas' : null, $course['new_assessments'] ? $course['new_assessments'].' asesmen' : null])->filter()->implode(' · ') }} menunggu</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>
    @endif
    <section class="student-day-overview" aria-label="Ringkasan hari ini">
        <a class="student-day-card is-attendance" href="{{ route('student.attendance') }}"><span class="student-day-icon" aria-hidden="true">✓</span><span class="student-day-copy"><strong>Presensi hari ini</strong>@forelse($studentTodaySchedules->take(2) as $item)<small>{{ $item['start_time'] }} · {{ $item['subject'] }} · {{ $item['attendance'] }}</small>@empty<small>Tidak ada jadwal presensi hari ini</small>@endforelse</span><span class="student-day-arrow" aria-hidden="true">›</span></a>
        <a class="student-day-card" href="{{ route('student.web',['section'=>'materi']) }}#materi"><span class="student-day-icon" aria-hidden="true">▤</span><span class="student-day-copy"><strong>Materi aktif</strong><small>{{ $materials->count() }} materi tersedia</small></span><span class="student-day-arrow" aria-hidden="true">›</span></a>
        <a class="student-day-card" href="{{ route('student.web',['section'=>'tugas']) }}#tugas"><span class="student-day-icon" aria-hidden="true">☷</span><span class="student-day-copy"><strong>Lembar kerja</strong><small>{{ $pendingWorksheetCount }} tugas belum dikirim</small></span><span class="student-day-arrow" aria-hidden="true">›</span></a>
    </section>
    <details class="card student-expandable-card" id="panduan" @if(request('section')==='panduan') open @endif>
        <summary><span>Panduan mudah menggunakan Portal Siswa</span><span class="student-expand-chevron" aria-hidden="true">⌄</span></summary>
        <div class="student-expandable-body">
            <p>Gunakan portal ini untuk membuka materi, mengerjakan tugas dari guru, mengikuti asesmen, dan menghubungi guru.</p>
            <ol>
                <li><strong>Masuk dengan aman.</strong> Gunakan NIS dan kata sandi yang diberikan sekolah. Jangan membagikan kata sandi. Jika lupa, hubungi guru atau admin sekolah.</li>
                <li><strong>Mulai dari Beranda.</strong> Periksa ringkasan jadwal, materi, lembar kerja, pesan, dan pemberitahuan guru.</li>
                <li><strong>Buka Materi.</strong> Pilih menu <em>Materi</em>, buka bab yang tersedia, lalu pilih materi untuk membaca atau membuka berkasnya. Materi tampil setelah guru memberi akses.</li>
                <li><strong>Kerjakan Lembar Kerja.</strong> Di Beranda, buka <em>Lembar kerja dari Guru</em>. Baca petunjuk dan batas pengumpulan, tulis jawaban, lalu pilih <em>Kirim lembar kerja</em>. Periksa status, nilai, atau catatan guru di bagian yang sama.</li>
                <li><strong>Kerjakan Asesmen.</strong> Bagian <em>Asesmen baru</em> berbeda dari lembar kerja. Buka asesmen yang ditugaskan dan ikuti petunjuk pada layar.</li>
                <li><strong>Lihat Jadwal dan Presensi.</strong> Buka menu <em>Jadwal</em> untuk melihat pelajaran. Pada menu <em>Presensi</em>, pilih status yang benar saat presensi dibuka. Isi alasan atau lampirkan bukti jika diminta.</li>
                <li><strong>Hubungi guru lewat Chat.</strong> Tulis pesan yang jelas dan sopan. Gunakan lampiran jika guru meminta berkas pendukung.</li>
                <li><strong>Periksa Profil.</strong> Buka <em>Profil</em> untuk mengelola foto atau mengganti kata sandi akun.</li>
            </ol>
            <p><strong>Materi atau tugas belum terlihat?</strong> Muat ulang Beranda dan pastikan internet tersambung. Jika masih belum ada, tanyakan kepada guru apakah materi atau tugas sudah ditetapkan untuk kelasmu.</p>
            <p><strong>Ingat:</strong> baca petunjuk, kerjakan dengan teliti, kirim jawaban, lalu periksa kembali statusnya.</p>
        </div>
    </details>
    <p class="student-home-practice-link"><a href="{{ route('student.practice') }}">Mulai latihan mandiri <span aria-hidden="true">→</span></a></p>
    <details class="card student-expandable-card teacher-messages" id="pesan">
        <summary><span>Pesan dari Guru</span><span class="student-expand-count">{{ $latestTeacherMessages->count() }}</span></summary>
        <div class="student-expandable-body"><div class="teacher-messages-heading"><p>Pesan terbaru untuk kelasmu</p><a href="{{ route('student.chat') }}">Buka semua pesan</a></div>
            @forelse($latestTeacherMessages as $message)
                <article class="teacher-message-preview">
                    <div class="teacher-message-meta"><strong>{{ $message->sender?->name ?? 'Guru' }}</strong> · {{ $message->created_at?->format('d/m/Y H:i') }}</div>
                    <h3>{{ $message->title }}</h3>
                    @if($message->body)<p class="text">{{ $message->body }}</p>@endif
                    @foreach($message->attachments as $attachment)
                        <a class="attachment-link" href="{{ route('student.chat.attachment',$attachment->id) }}">📎 {{ $attachment->name }}</a>
                    @endforeach
                </article>
            @empty
                <p id="teacher-messages-empty">Belum ada pesan dari guru untuk kelasmu.</p>
            @endforelse
        </div>
    </details>
    <div class="grid student-home-dashboard-grid">
        <details class="card student-expandable-card" id="tugas" @if(request('section')==='tugas') open @endif>
            <summary><span>Lembar kerja dari Guru</span><span class="student-expand-count">{{ $worksheets->count() }}</span></summary>
            <div class="student-expandable-body">
                @if(request('section')==='tugas' && session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
                @forelse($worksheets as $item)
                    <article>
                        <strong>{{ $item['title'] }}</strong>
                        <p>Materi: {{ $item['material'] }}</p>
                        <p>Petunjuk guru: {{ $item['instructions'] }}</p>
                        @if($item['due_at'])<p>Batas pengumpulan: {{ \Carbon\CarbonImmutable::parse($item['due_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>@endif
                        <p>Status: {{ $item['status'] }}</p>
                        @if($item['submission_id'] && ($item['file_name'] || $item['link_url']))
                            <p>Terkirim:
                                @if($item['file_name'])<a href="{{ route('student.assignment.file',$item['submission_id']) }}" target="_blank" rel="noopener">📄 {{ $item['file_name'] }}</a>@endif
                                @if($item['link_url'])<a href="{{ $item['link_url'] }}" target="_blank" rel="noopener nofollow">🔗 Tautan tugas</a>@endif
                            </p>
                        @endif
                        @if($item['score'])
                            <p><strong>Nilai: {{ $item['score']['value'] }}/100</strong></p>
                            @if($item['score']['feedback'])<p>Catatan guru: {{ $item['score']['feedback'] }}</p>@endif
                        @endif
                        @if($item['remedial'])
                            <p class="notice">Nilaimu belum mencapai KKM {{ $item['kkm'] }}. Perbaiki jawabanmu lalu kirim ulang untuk dinilai kembali.</p>
                        @endif
                        @if($item['prerequisite'] ?? null)
                            <p class="notice">🔒 Kerjakan dulu asesmen awal <a href="{{ route('student.assessment',$item['prerequisite']['id']) }}">{{ $item['prerequisite']['title'] }}</a> untuk membuka tugas ini.</p>
                        @elseif(!$item['score'] || $item['remedial'])
                            <form class="form-grid" method="post" enctype="multipart/form-data" action="{{ route('student.assignment.submit',$item['id']) }}">
                                @csrf
                                <p class="student-task-hint">Kirim jawaban dengan salah satu cara berikut (boleh lebih dari satu).</p>
                                <label>1. Tulis jawaban
                                    <textarea name="body" rows="6" maxlength="20000">{{ $item['body'] }}</textarea>
                                </label>
                                <label>2. Unggah berkas PDF (maks. 10 MB)
                                    <input type="file" name="file" accept="application/pdf,.pdf">
                                    @if($item['file_name'])<small>Berkas saat ini: <a href="{{ route('student.assignment.file',$item['submission_id']) }}" target="_blank" rel="noopener">📄 {{ $item['file_name'] }}</a>. Unggah berkas baru untuk menggantinya.</small>@endif
                                </label>
                                <label>3. Tautan penyimpanan tugas (Google Drive, dsb.)
                                    <input type="url" name="link_url" maxlength="1000" placeholder="https://drive.google.com/..." value="{{ $item['link_url'] }}">
                                </label>
                                <button class="button-link" type="submit">{{ $item['remedial'] ? 'Kirim perbaikan' : ($item['submission_id'] ? 'Perbarui jawaban' : 'Kirim lembar kerja') }}</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p>Belum ada lembar kerja yang ditetapkan untuk kelasmu.</p>
                @endforelse
            </div>
        </details>
        <details class="card student-expandable-card" id="asesmen" @if(request('section')==='asesmen') open @endif>
            <summary><span>Asesmen baru</span><span class="student-expand-count">{{ $newAssessmentCount }}</span></summary>
            <div class="student-expandable-body">
                @forelse($assessments->where('status','new') as $item)
                    <article>
                        <strong>{{ $item['title'] }}</strong>
                        <p>Materi: {{ $item['material'] }} · Guru: {{ $item['teacher'] }}</p>
                        <p>Status: Belum dikerjakan{{ $item['due_date'] ? ' · Batas '.$item['due_date']->format('d/m/Y H:i') : '' }}</p>
                        @if($item['unread']) <span class="notice">Baru</span> @endif
                        <p><a href="{{ route('student.assessment',$item['id']) }}">Tampilkan dan kerjakan</a></p>
                    </article>
                @empty
                    <p>Belum ada asesmen baru untuk kelasmu.</p>
                @endforelse
            </div>
        </details>
        <details class="card student-expandable-card" id="materi" @if(request('section')==='materi') open @endif>
            <summary><span>Materi aktif</span><span class="student-expand-count">{{ $materials->count() }}</span></summary>
            <div class="student-expandable-body">
                @forelse($materials->groupBy('chapter') as $chapter=>$chapterMaterials)
                    <details name="student-material-chapters" class="student-material-chapter">
                        <summary>Bab {{ $chapter ?: 'lainnya' }} <span>{{ $chapterMaterials->count() }} materi</span></summary>
                        @foreach($chapterMaterials as $item)
                            <button type="button" class="student-material-card" data-student-material
                                data-material-url="{{ route('student.material',$item->id) }}"
                                data-files-url="{{ route('student.material',$item->id) }}#berkas"
                                data-references-url="{{ route('student.material',$item->id) }}#referensi"
                                data-title="{{ $item->title }}"><span class="student-material-book" aria-hidden="true">▤</span><span><strong>{{ $item->title }}</strong><small>Buka menu materi</small></span><span aria-hidden="true">›</span></button>
                        @endforeach
                        <div class="student-material-extra-actions"><a href="{{ route('student.practice') }}">Kerjakan latihan</a><a href="{{ route('student.reflections') }}">Lihat refleksi</a></div>
                    </details>
                @empty
                    <p>Belum ada materi untuk kelasmu.</p>
                @endforelse
            </div>
        </details>
        <details class="card student-expandable-card">
            <summary><span>Refleksi pembelajaran</span><span class="student-expand-chevron" aria-hidden="true">⌄</span></summary>
            <div class="student-expandable-body"><p>Tulis refleksi untuk materi yang sedang dipelajari.</p><a class="button-link" href="{{ route('student.reflections') }}">Buka refleksi</a></div>
        </details>
    </div>
    <details class="card student-expandable-card" id="riwayat" @if(request('section')==='riwayat') open @endif><summary><span>Riwayat dan nilai</span><span class="student-expand-count">{{ $history->count() }}</span></summary><div class="student-expandable-body">
        @forelse($history as $row)
            <article>
                <strong>{{ $titles[$row->assessment_id] ?? 'Asesmen' }}</strong>
                <p>Sudah dikumpulkan · {{ $row->finished_at?->format('d/m/Y H:i') }}</p>
                @if($row->web_published_at)
                    <p>Nilai {{ $row->result['percent'] }}% · {{ $row->result['predicate'] }}</p>
                @elseif(($row->result['status'] ?? null) === 'belum_dinilai')
                    <p>Menunggu penilaian guru.</p>
                @else
                    <p>Sudah dinilai · menunggu guru menerbitkan nilai.</p>
                @endif
            </article>
        @empty
            <p>Belum ada hasil yang dikumpulkan.</p>
        @endforelse
    </div></details>
    <details class="card student-expandable-card"><summary><span>Umpan balik guru</span><span class="student-expand-count">{{ $teacherFeedback->count() }}</span></summary><div class="student-expandable-body">
        @forelse($teacherFeedback as $entry)
            <article><strong>{{ $entry->teacher?->name ?? 'Guru' }} · {{ str_replace('_',' ',$entry->kind) }}</strong>
                <p>{{ $entry->created_at?->format('d/m/Y H:i') }}</p><p class="text">{{ $entry->body }}</p></article>
        @empty
            <p>Belum ada umpan balik dari guru.</p>
        @endforelse
    </div></details>
    <details class="card student-expandable-card"><summary><span>Grafik perkembangan nilai</span><span class="student-expand-chevron" aria-hidden="true">⌄</span></summary><div class="student-expandable-body">
        @php($chartRows = $history->filter(fn($row)=>$row->web_published_at && isset($row->result['percent']))->take(8)->reverse())
        @if($chartRows->isEmpty())
            <p>Grafik akan muncul setelah nilai asesmen diterbitkan guru.</p>
        @else
            <div class="score-chart" role="img" aria-label="Grafik nilai asesmen terakhir">
                @foreach($chartRows as $row)
                    <div class="score-column" title="{{ $titles[$row->assessment_id] ?? 'Asesmen' }}: {{ $row->result['percent'] }}%">
                        <strong>{{ $row->result['percent'] }}%</strong><span class="score-bar" style="height:{{ max(4,min(100,(int)$row->result['percent'])) }}%"></span>
                        <small>{{ $row->finished_at?->format('d/m') }}</small>
                    </div>
                @endforeach
            </div>
        @endif
    </div></details>
    <details class="card student-expandable-card" id="profile" @if(request('section')==='profile') open @endif><summary><span>Profil dan pengaturan akun</span><span class="student-expand-chevron" aria-hidden="true">⌄</span></summary><div class="student-expandable-body"><h2>Profil siswa</h2><p>{{ $student->user->name }} · {{ $student->nis }} · {{ $student->classroom->name }}</p>
        <div class="student-profile-photo-wrap">
            @if($student->user->photo_path)
                <img class="student-profile-photo" src="{{ route('student.photo',['v'=>$student->user->updated_at?->timestamp]) }}" alt="Foto profil {{ $student->user->name }}" width="112" height="112">
            @else
                <span class="student-profile-photo-placeholder" aria-label="Belum ada foto profil">{{ mb_strtoupper(mb_substr($student->user->name,0,1)) }}</span>
            @endif
            <p class="text-muted">Foto profil akan otomatis diubah ke WebP dan disesuaikan maksimal 512 × 512 piksel.</p>
        </div>
        <form class="form-grid" method="post" enctype="multipart/form-data" action="{{ route('student.photo.upload') }}">
            @csrf
            <label>Unggah foto profil · JPG, PNG, atau WebP · maksimal 2 MB<input type="file" name="photo" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" required></label>
            <button type="submit">Unggah foto</button>
        </form>
        @if(session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
        <h3>Ganti kata sandi</h3>
        <p class="text-muted">Masukkan kata sandi saat ini, lalu buat kata sandi baru minimal 12 karakter.</p>
        <form class="form-grid" method="post" action="{{ route('student.password') }}">
            @csrf
            <label>Kata sandi saat ini<input type="password" name="current_password" autocomplete="current-password" maxlength="72" required></label>
            <label>Kata sandi baru<input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            <label>Ulangi kata sandi baru<input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            <button type="submit">Simpan kata sandi baru</button>
        </form>
        <form method="post" action="{{ route('student.logout') }}">@csrf<button type="submit">Keluar dari portal</button></form>
    </div></details>
    <dialog class="student-action-sheet" id="student-material-sheet" aria-labelledby="student-sheet-title">
        <button type="button" class="student-sheet-handle" aria-label="Geser ke bawah untuk menutup"><span></span></button>
        <div class="student-sheet-heading"><span>Materi pembelajaran</span><button type="button" class="student-sheet-close" aria-label="Tutup">×</button><h2 id="student-sheet-title">Pilih kegiatan</h2><p data-sheet-material-title></p></div>
        <div class="student-sheet-actions">
            <a data-sheet-action="material" href="#"><span>📖</span><strong>Daftar Materi</strong><small>Baca materi dan ringkasannya</small></a>
            <a data-sheet-action="practice" href="{{ route('student.practice') }}"><span>📝</span><strong>Latihan</strong><small>Kerjakan latihan mandiri</small></a>
            <a data-sheet-action="diagnosis" href="{{ route('student.web',['section'=>'asesmen']) }}#asesmen"><span>🎯</span><strong>Diagnosa Awal</strong><small>Lihat asesmen yang dibagikan guru</small></a>
            <a data-sheet-action="mastery" href="{{ route('student.web',['section'=>'riwayat']) }}#riwayat"><span>📊</span><strong>Ketuntasan Belajar</strong><small>Lihat hasil dan perkembangan nilai</small></a>
            <a data-sheet-action="files" href="#"><span>📥</span><strong>Berkas dan unduhan</strong><small>Buka PDF, gambar, video, atau lampiran</small></a>
            <a data-sheet-action="references" href="#"><span>🔗</span><strong>Referensi Tambahan</strong><small>Buka tautan bacaan dan video</small></a>
        </div>
    </dialog>
    <script>
        document.addEventListener('DOMContentLoaded',()=>{
            const sheet=document.getElementById('student-material-sheet');if(!sheet)return;
            const links=Object.fromEntries([...sheet.querySelectorAll('[data-sheet-action]')].map(link=>[link.dataset.sheetAction,link]));
            const title=sheet.querySelector('[data-sheet-material-title]');
            document.querySelectorAll('[data-student-material]').forEach(button=>button.addEventListener('click',()=>{
                links.material.href=button.dataset.materialUrl;links.files.href=button.dataset.filesUrl;links.references.href=button.dataset.referencesUrl;
                title.textContent=button.dataset.title||'Pilih kegiatan pembelajaran';sheet.showModal();
            }));
            sheet.querySelector('.student-sheet-close').addEventListener('click',()=>sheet.close());
            sheet.addEventListener('click',event=>{if(event.target===sheet)sheet.close()});
            const handle=sheet.querySelector('.student-sheet-handle');let startY=0;
            handle.addEventListener('pointerdown',event=>{startY=event.clientY;handle.setPointerCapture(event.pointerId)});
            handle.addEventListener('pointerup',event=>{if(event.clientY-startY>75)sheet.close();startY=0});
        });
    </script>
@elseif($screen === 'course')
    @if(session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
    <section class="card student-course-head">
        <a class="student-course-back" href="{{ route('student.web') }}">‹ Beranda</a>
        <p class="student-home-eyebrow">{{ $course->classroom?->name }} · {{ $course->teacher?->name ?? 'Guru belum ditentukan' }}</p>
        <h1>{{ $course->subject->name }}</h1>
        <span class="student-course-progress" role="img" aria-label="Ketuntasan TP {{ $detail['totals']['progress'] }} persen"><span style="width:{{ $detail['totals']['progress'] }}%"></span></span>
        @if($detail['self_paced'])
            <p class="student-course-rule">🚀 <strong>Alur mandiri (akselerasi):</strong> kerjakan semua tugas di pekan yang terbuka. Bila semua tugas dinilai minimal <strong>{{ $detail['kkm'] }}</strong>, pekan itu tuntas dan pekan berikutnya langsung terbuka, tanpa perlu menunggu jadwal. {{ $detail['totals']['chapters_done'] }} dari {{ $detail['totals']['chapters'] }} pekan tuntas.</p>
        @endif
        <p>{{ $detail['totals']['objectives_done'] }} dari {{ $detail['totals']['objectives'] }} TP tuntas · {{ $detail['totals']['pending_tasks'] }} tugas belum dikirim · {{ $detail['totals']['new_assessments'] }} asesmen belum dikerjakan</p>
        @if($detail['schedules']->isNotEmpty())
            <h2>Pertemuan berikutnya</h2>
            <ul class="student-course-schedule">
                @foreach($detail['schedules'] as $meeting)
                    <li><strong>{{ \Carbon\Carbon::parse($meeting->scheduled_date)->translatedFormat('l, d M') }} · {{ substr($meeting->start_time,0,5) }}</strong>{{ $meeting->lesson_topic ? ' · '.$meeting->lesson_topic : '' }}</li>
                @endforeach
            </ul>
        @endif
    </section>
    @forelse($detail['modules']->groupBy('semester') as $semester=>$modules)
        <h2 class="student-course-semester">Semester {{ $semester }}</h2>
        @foreach($modules as $module)
            <section class="card student-course-module">
                <h3>{{ $module['title'] }}</h3>
                @foreach($module['chapters'] as $chapter)
                    @if($chapter['locked'])
                    <div class="student-course-chapter is-locked"><span>🔒 {{ $chapter['title'] }}</span><small>Terbuka setelah pekan sebelumnya tuntas</small></div>
                    @continue
                    @endif
                    <details class="student-course-chapter{{ $chapter['done'] ? ' is-done' : '' }}" @if($chapter['id'] === $detail['current']) open @endif>
                        <summary><span>{{ $chapter['done'] ? '✓ ' : '' }}@if(!$detail['self_paced'])Bab {{ $chapter['chapter'] }} · @endif{{ $chapter['title'] }}</span>
                            <small>{{ $chapter['done'] ? 'Tuntas' : ($chapter['prerequisite'] ? '🎯 Asesmen awal dulu' : $chapter['objectives']->where('done',true)->count().'/'.$chapter['objectives']->count().' TP') }}</small></summary>
                        @if($chapter['prerequisite'])
                            <a class="student-course-item is-todo is-prerequisite" href="{{ route('student.assessment',$chapter['prerequisite']['id']) }}"><span aria-hidden="true">🎯</span><span><strong>Langkah 1: {{ $chapter['prerequisite']['title'] }}</strong><small>Asesmen awal · kerjakan dulu untuk membuka materi, tugas, dan asesmen bab ini</small></span></a>
                            <div class="student-course-item is-locked-item"><span aria-hidden="true">🔒</span><span><strong>Baca materi</strong><small>Terbuka setelah asesmen awal dikumpulkan</small></span></div>
                            @if($chapter['tasks']->isNotEmpty() || $chapter['assessments']->isNotEmpty())
                                <div class="student-course-item is-locked-item"><span aria-hidden="true">🔒</span><span><strong>{{ $chapter['tasks']->count() }} tugas · {{ $chapter['assessments']->count() }} asesmen</strong><small>Terbuka setelah asesmen awal dikumpulkan</small></span></div>
                            @endif
                        @else
                        <a class="student-course-item is-material" href="{{ route('student.material',$chapter['id']) }}"><span aria-hidden="true">▤</span><span><strong>Baca materi</strong><small>Isi, berkas, dan tautan</small></span></a>
                        @foreach($chapter['tasks'] as $task)
                            <a class="student-course-item" href="{{ route('student.web',['section'=>'tugas']) }}#tugas"><span aria-hidden="true">☷</span><span><strong>{{ $task['title'] }}</strong><small>Tugas · {{ $task['status'] }}{{ $task['due_at'] ? ' · Batas '.\Carbon\Carbon::parse($task['due_at'])->format('d/m H:i') : '' }}</small></span></a>
                        @endforeach
                        @foreach($chapter['assessments'] as $item)
                            @if($item['done'])
                                <a class="student-course-item" href="{{ route('student.web',['section'=>'riwayat']) }}#riwayat"><span aria-hidden="true">✓</span><span><strong>{{ $item['title'] }}</strong><small>Asesmen {{ $item['type'] }} · Sudah dikerjakan</small></span></a>
                            @else
                                <a class="student-course-item is-todo" href="{{ route('student.assessment',$item['id']) }}"><span aria-hidden="true">🎯</span><span><strong>{{ $item['title'] }}</strong><small>Asesmen {{ $item['type'] }} · Kerjakan{{ $item['due_date'] ? ' · Batas '.$item['due_date']->format('d/m H:i') : '' }}</small></span></a>
                            @endif
                        @endforeach
                        @endif
                        @if($detail['self_paced'] && !$chapter['done'] && $chapter['tasks']->isEmpty())
                            <form method="post" action="{{ route('student.material.finish',$chapter['id']) }}" class="student-course-finish">@csrf
                                <button class="button-link" type="submit">✓ Selesai dipelajari, buka pekan berikutnya</button></form>
                        @endif
                        @if($chapter['objectives']->isNotEmpty())
                            <ul class="student-course-tp">
                                @foreach($chapter['objectives'] as $tp)<li @class(['is-done'=>$tp['done']])>{{ $tp['done'] ? '✓' : '○' }} {{ $tp['code'] }} {{ $tp['name'] }}</li>@endforeach
                            </ul>
                        @endif
                    </details>
                @endforeach
            </section>
        @endforeach
    @empty
        <section class="card empty-state"><h2>Belum ada materi yang dibuka</h2><p>Materi akan muncul di sini setelah guru membukanya untuk kelasmu.</p></section>
    @endforelse
@elseif($screen === 'material')
    @if($preview ?? false)<p class="notice" role="status">👁 Pratinjau guru: begini tampilan materi ini di portal siswa. Halaman ini hanya untuk dilihat.</p>@endif
    <article class="card"><h1>{{ $material->title }}</h1>
        @if(($prerequisites ?? collect())->isNotEmpty())
            <section class="recall" aria-labelledby="ingat-kembali">
                <h2 id="ingat-kembali">Ingat kembali sebelum mulai</h2>
                <p>Bab ini memakai pemahaman dari bab berikut. Baca lagi ringkasannya bila sudah lupa.</p>
                @foreach($prerequisites as $item)
                    <details @if($item['strength']==='wajib') open @endif>
                        <summary><span class="recall-tag recall-{{ $item['strength'] }}">{{ $item['strength']==='wajib' ? 'Perlu dikuasai' : 'Membantu' }}</span>
                            Kelas {{ $item['grade'] }} · Bab {{ $item['chapter'] }} · {{ $item['title'] }}</summary>
                        @if($item['reason'])<p class="recall-why">{{ $item['reason'] }}</p>@endif
                        @if($item['summary'])<div class="text">{{ $item['summary'] }}</div>@endif
                        @if(($item['open'] ?? false) && !($preview ?? false))<p><a href="{{ route('student.material',$item['material_id']) }}">Buka bab ini</a></p>@endif
                    </details>
                @endforeach
            </section>
        @endif
        <div class="text">{{ $material->body }}</div>
        @if($material->summary)<h2>Ringkasan</h2><div class="text">{{ $material->summary }}</div>@endif
        <h2 id="referensi">Tautan materi</h2>
        @forelse($links as $link)
            <p><a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ $link->title }} · Buka tautan</a></p>
        @empty
            <p>Belum ada tautan tambahan untuk materi ini.</p>
        @endforelse
        <h2 id="berkas">Berkas materi</h2>
        @forelse($media as $file)
            @php($fileUrl = isset($mediaUrl) ? $mediaUrl($file) : route('student.material.media',[$material->id,$file->id]))
            <div class="my-4">
                @if(str_starts_with($file->mime,'image/'))
                    <a href="{{ $fileUrl }}" target="_blank" rel="noopener">{{ $file->name }} · Buka gambar</a>
                    <img src="{{ $fileUrl }}" alt="{{ $file->name }}" loading="lazy" style="max-width:100%;height:auto">
                @elseif($file->mime === 'video/mp4')
                    <p>{{ $file->name }}</p><video controls preload="metadata" style="width:100%;max-height:28rem"><source src="{{ $fileUrl }}" type="video/mp4"></video>
                @elseif($file->mime === 'application/pdf')
                    <a href="{{ $fileUrl }}" target="_blank" rel="noopener">Buka atau unduh PDF · {{ $file->name }}</a>
                @else
                    <a href="{{ $fileUrl }}">📄 Unduh dokumen · {{ $file->name }} ({{ number_format($file->bytes/1024,0) }} KB)</a>
                @endif
            </div>
        @empty
            <p>Belum ada berkas tambahan untuk materi ini.</p>
        @endforelse
    </article>
@elseif($screen === 'practice')
    <section class="card">
        <h1>Latihan</h1>
        <p>Pilih teknik latihan. Jawaban dinilai server, pembahasan dan skor muncul setelah dikumpulkan.</p>
        @if(isset($practiceResult))
            @php($modeLabels = ['mandiri'=>'Mandiri','terarah'=>'Terarah','acak'=>'Acak','bertahap'=>'Bertahap','kompetensi'=>'Kompetensi'])
            <h2>{{ $practiceResult->material?->title ?? 'Materi' }} · {{ $modeLabels[$practiceResult->mode] ?? 'Latihan' }}</h2>
            <p class="score-result">Nilai {{ $practiceResult->score }}% · {{ count($practiceResult->answers ?? []) }} soal · {{ $practiceResult->elapsed_seconds }} detik</p>
            <p class="notice">@if($practiceResult->score >= 80) Pemahamanmu sudah baik. Baca pembahasan, lalu lanjutkan ke materi atau tingkat berikutnya. @else Baca kembali bagian materi yang masih sulit dan pembahasan jawaban, kemudian ulangi latihan untuk memperkuat pemahaman. @endif</p>
            @if($practiceResult->mode==='bertahap')
                <p>{{ $practiceResult->score>=80 ? 'Level selesai. Level selanjutnya terbuka pada sesi berikutnya.' : 'Coba lagi untuk menuntaskan level ini dengan nilai minimal 80%.' }}</p>
            @endif
            @foreach($practiceResult->answers ?? [] as $answer)
                <article class="practice-result">
                    <strong>{{ $loop->iteration }}. {{ $answer['prompt'] }}</strong>
                    <p>{{ $answer['correct'] ? 'Benar' : ($answer['selected']===null ? 'Tidak dijawab' : 'Belum tepat') }} · Jawaban benar: {{ $answer['choices'][$answer['correct_index']] ?? '—' }}</p>
                    @if($answer['explanation']) <p>{{ $answer['explanation'] }}</p> @endif
                </article>
            @endforeach
            <a class="button-link" href="{{ route('student.practice') }}">Pilih latihan lain</a>
        @elseif(isset($practiceAttempt))
            @php($secondsLeft = max(0,1200-abs($practiceAttempt->started_at->diffInSeconds(now()))))
            <h2>{{ $practiceMaterial->title }}</h2>
            <p>{{ count($practiceQuestions) }} soal · Teknik {{ ucfirst($practiceAttempt->mode) }}@if($practiceAttempt->difficulty_level) · Level {{ ['easy'=>'Mudah','medium'=>'Sedang','hard'=>'Sulit'][$practiceAttempt->difficulty_level] }}@endif</p>
            @if($practiceAttempt->mode==='kompetensi') <p id="practice-timer" data-seconds="{{ $secondsLeft }}" role="timer">Sisa waktu: 20:00</p> @endif
            <form id="practice-form" method="post" action="{{ route('student.practice.submit',$practiceAttempt->id) }}">
                @csrf
                @foreach($practiceQuestions as $question)
                    <fieldset class="card practice-question"><legend>Soal {{ $loop->iteration }}</legend><p>{{ $question['prompt'] }}</p>
                        @foreach($question['choices'] as $index=>$choice)
                            <label class="choice"><input type="radio" name="answers[{{ $question['id'] }}]" value="{{ $index }}"> {{ $choice }}</label>
                        @endforeach
                    </fieldset>
                @endforeach
                <button class="button-link" type="submit">Kumpulkan latihan</button>
            </form>
            @if($practiceAttempt->mode==='kompetensi')
                <script defer src="{{ asset('student/practice.js') }}"></script>
            @endif
        @else
            <form method="post" action="{{ route('student.practice.start') }}" class="form-grid" id="practice-start">
                @csrf
                <label>Teknik latihan
                    <select name="mode" id="practice-mode" required>
                        <option value="mandiri">Latihan Mandiri · pilih materi dan jumlah soal</option>
                        <option value="terarah">Latihan Terarah · mengikuti tugas dari guru</option>
                        <option value="acak">Latihan Acak · tingkat mudah, sedang, dan sulit berimbang</option>
                        <option value="bertahap">Latihan Bertahap · naik level setelah nilai minimal 80%</option>
                        <option value="kompetensi">Latihan Kompetensi · simulasi dengan timer 20 menit</option>
                    </select>
                </label>
                <label id="practice-material-wrap">Materi
                    <select name="material_id"><option value="">Pilih materi</option>@foreach($materials as $item)<option value="{{ $item->id }}">{{ $item->title }}</option>@endforeach</select>
                </label>
                <label id="practice-assignment-wrap" hidden>Tugas latihan dari guru
                    <select name="assignment_id"><option value="">Pilih tugas</option>@foreach($practiceAssignments as $item)<option value="{{ $item->id }}">{{ $item->title }} · {{ $item->practice_question_count ?: 10 }} soal</option>@endforeach</select>
                </label>
                <label id="practice-count-wrap">Jumlah soal
                    <select name="question_count"><option value="5">5 soal</option><option value="10" selected>10 soal</option><option value="20">20 soal</option><option value="40">Sampai 40 soal</option></select>
                </label>
                <button class="button-link" type="submit">Mulai latihan</button>
            </form>
            <script defer src="{{ asset('student/practice.js') }}"></script>
        @endif
    </section>
    <section class="card"><h2>Riwayat latihan</h2>
        @forelse($practiceHistory as $attempt)
            <p><a href="{{ $attempt->finished_at ? route('student.practice.result',$attempt->id) : route('student.practice') }}">{{ $attempt->material?->title ?? 'Materi' }} · {{ ucfirst($attempt->mode) }} · {{ $attempt->score===null?'Belum selesai':$attempt->score.'%' }} · {{ $attempt->created_at?->format('d/m/Y H:i') }}</a></p>
        @empty <p>Belum ada riwayat latihan.</p> @endforelse
    </section>
@elseif($screen === 'reflection')
    <section class="card">
        <h1>Refleksi Pembelajaran</h1>
        <p>Jawaban disimpan sebagai riwayat. Guru dapat membaca dan memberikan tanggapan.</p>
        @if(session('success')) <p class="notice" role="status">{{ session('success') }}</p> @endif
        <form method="post" action="{{ route('student.reflections.save') }}" class="form-grid">
            @csrf
            <label>Materi<select name="material_id" required><option value="">Pilih materi</option>@foreach($materials as $item)<option value="{{ $item->id }}">Bab {{ $item->chapter }} · {{ $item->title }}</option>@endforeach</select></label>
            @php($prompts = ['important'=>'Apa hal paling penting yang saya pelajari hari ini?','understood'=>'Bagian mana yang paling saya pahami?','difficult'=>'Bagian mana yang masih sulit dipahami?','questions'=>'Pertanyaan apa yang masih ingin saya tanyakan?','feelings'=>'Bagaimana perasaan saya saat mempelajari materi ini?','plan'=>'Apa rencana saya untuk meningkatkan pemahaman materi ini?'])
            @foreach($prompts as $key=>$prompt)<label>{{ $prompt }}<textarea name="responses[{{ $key }}]" rows="3" maxlength="3000" required>{{ old('responses.'.$key) }}</textarea></label>@endforeach
            <button class="button-link" type="submit">Simpan refleksi</button>
        </form>
    </section>
    <section class="card"><h2>Histori refleksi</h2>
        @forelse($reflectionHistory as $entry)
            <details class="reflection-entry"><summary>{{ $entry->material?->title ?? 'Materi arsip' }} · {{ $entry->created_at?->format('d/m/Y H:i') }}</summary>
                @foreach($prompts as $key=>$prompt)<p><strong>{{ $prompt }}</strong><br>{{ $entry->responses[$key] ?? '—' }}</p>@endforeach
                @if($entry->teacher_feedback)<p class="notice"><strong>Tanggapan guru</strong><br>{{ $entry->teacher_feedback }}</p>@else<p class="text-muted">Menunggu tanggapan guru.</p>@endif
            </details>
        @empty <p>Belum ada refleksi tersimpan.</p> @endforelse
    </section>
@elseif($screen === 'chat')
    <section class="card chat-page" data-user-id="{{ $student->user_id }}" data-poll-url="{{ route('student.chat.poll') }}" data-attachment-url="{{ url('/siswa/diskusi/lampiran/__MESSAGE_ID__') }}" data-older-url="{{ route('student.chat.older') }}" data-home-url="{{ route('student.web') }}" data-info-url="{{ url('/siswa/diskusi/pesan/__MESSAGE_ID__/info') }}" data-unread-url="{{ url('/siswa/diskusi/pesan/__MESSAGE_ID__/unread') }}" data-delete-url="{{ url('/siswa/diskusi/pesan/__MESSAGE_ID__') }}">
        <div class="chat-header"><div class="chat-avatar" aria-hidden="true">💬</div><div><h1>Pesan dan Diskusi</h1><p><span id="chat-presence">Memeriksa status guru…</span></p></div><span id="chat-unread" class="chat-header-badge" role="status" aria-live="polite"></span></div>
        <p class="chat-instructions">Pesan diperbarui otomatis. Tekan lama pesan di HP atau klik kanan di laptop untuk aksi pesan.</p>
        @if(session('success')) <p class="notice" role="status">{{ session('success') }}</p> @endif
        <label>Cari pesan<input id="chat-search" type="search" placeholder="Cari judul atau isi pesan"></label>
        <div id="chat-new-banner" class="notice" hidden>Pesan baru tersedia. <button type="button" id="chat-refresh">Tampilkan pesan</button></div>
        <div id="chat-message-list" class="chat-list" aria-live="polite">
            @if($chatHasMore ?? false)<div class="chat-load-more-wrap"><button type="button" id="chat-load-older" class="chat-load-more">Muat pesan sebelumnya</button></div>@endif
            @php($lastChatDate = null)
            @forelse($chatMessages as $message)
                @php($messageDate = $message->created_at?->format('Y-m-d'))
                @if($messageDate !== $lastChatDate)<div class="chat-day" data-chat-day="{{ $messageDate }}"><span>{{ $message->created_at?->translatedFormat('j F Y') }}</span></div>@php($lastChatDate = $messageDate)@endif
                <article class="chat-message {{ (int)$message->sender_id === (int)$student->user_id ? 'is-outgoing' : 'is-incoming' }} {{ $message->pinned_at?'is-pinned':'' }}" data-message-id="{{ $message->id }}" data-sender-id="{{ $message->sender_id }}" data-sender-name="{{ $message->sender?->name ?? 'Pengguna' }}" data-title="{{ $message->title }}" data-body="{{ $message->body }}" data-scope="{{ $message->scope }}" data-search="{{ mb_strtolower($message->title.' '.$message->body) }}" data-created-at="{{ $message->created_at?->toIso8601String() }}" data-pinned="{{ $message->pinned_at ? '1':'0' }}" data-receipt-status="{{ $message->receipt['status'] ?? 'sent' }}">
                    @if($message->scope !== 'private')<div class="chat-sender">{{ $message->sender?->name ?? 'Pengguna' }}</div>@endif
                    @if($message->reply)<div class="chat-reply-preview"><strong>{{ $message->reply->sender?->name ?? 'Pesan dibalas' }}</strong><span>{{ $message->reply->body ?: ($message->reply->title ?: 'Lampiran') }}</span></div>@endif
                    @if($message->title)<h2>{{ $message->title }}</h2>@endif
                    @if($message->body)<p class="chat-body">{{ $message->body }}</p>@endif
                    @foreach($message->attachments as $attachment)<a class="attachment-link" data-file-name="{{ $attachment->name }}" href="{{ route('student.chat.attachment',$attachment->id) }}" target="_blank" rel="noopener noreferrer">📎 {{ $attachment->name }} ({{ number_format($attachment->bytes/1024,0) }} KB)</a>@endforeach
                    <div class="chat-foot">@if($message->pinned_at)<span class="chat-pinned">Disematkan</span>@endif<time>{{ $message->created_at?->format('H:i') }}</time>@if((int)$message->sender_id === (int)$student->user_id)<span class="chat-receipt {{ ($message->receipt['status'] ?? '') === 'read'?'is-read':'' }}" aria-label="{{ ($message->receipt['status'] ?? '') === 'read'?'Sudah dibaca':(($message->receipt['status'] ?? '') === 'delivered'?'Terkirim ke perangkat':'Terkirim') }}">{{ in_array($message->receipt['status'] ?? 'sent',['read','delivered'],true)?'✓✓':'✓' }}</span>@endif</div>
                </article>
            @empty <p>Belum ada pesan di ruang diskusi kelas ini.</p> @endforelse
        </div>
        <form id="student-chat-form" method="post" action="{{ route('student.chat.send') }}" enctype="multipart/form-data" class="form-grid chat-composer">
            @csrf
            <input type="hidden" name="reply_to" id="chat-reply-id" value="{{ request('reply_to') }}">
            <div id="chat-reply-label" class="chat-reply-box" hidden><div><strong id="chat-reply-sender">Balas pesan</strong><span id="chat-reply-text"></span></div><button type="button" id="chat-cancel-reply" aria-label="Batal membalas">×</button></div>
            <label>Ruang
                <select name="scope" id="chat-scope"><option value="private">Privat dengan guru</option><option value="class">Diskusi kelas</option><option value="material">Diskusi berdasarkan materi</option></select>
            </label>
            <label id="chat-material-wrap" hidden>Materi
                <select name="material_id"><option value="">Pilih materi</option>@foreach($chatMaterials as $item)<option value="{{ $item->id }}">{{ $item->title }}</option>@endforeach</select>
            </label>
            <label>Judul (opsional)<input name="title" maxlength="150" placeholder="Topik diskusi"></label>
            <label>Pesan
                <textarea name="body" id="chat-body" rows="3" maxlength="5000" placeholder="Ketik pesan atau gunakan @nama untuk menyebut teman"></textarea>
            </label>
            <div class="emoji-row" aria-label="Sisipkan emoji">
                @foreach(['😊','🙏','👍','💡','📚'] as $emoji)<button type="button" class="emoji-insert" data-emoji="{{ $emoji }}" aria-label="Sisipkan {{ $emoji }}">{{ $emoji }}</button>@endforeach
            </div>
            <label>Lampiran · JPG, PNG, WebP, PDF, DOC, DOCX · maks. 3 file, 5 MiB per file, total 6 MiB
                <input name="attachments[]" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,.doc,.docx">
            </label>
            <p id="chat-upload-warning" class="notice" role="alert" hidden></p>
            <p class="text-muted">Gambar besar akan diperkecil di perangkat sebelum dikirim. File disimpan privat dan hanya bisa dibuka anggota ruang.</p>
            <button class="button-link" type="submit">Kirim pesan</button>
        </form>
        <dialog id="chat-info-dialog" class="chat-info-dialog"><div class="chat-info-card"><button type="button" id="chat-info-close" class="chat-info-close">Tutup</button><h2>Info pesan</h2><p id="chat-info-message"></p><h3 id="chat-info-read-title">Sudah membaca (0)</h3><ul id="chat-info-readers"></ul><h3 id="chat-info-unread-title">Belum membaca (0)</h3><ul id="chat-info-unread"></ul><small id="chat-info-delivery"></small></div></dialog>
    </section>
@elseif($screen === 'assessment')
    <h1>{{ $assessment->title }}</h1>
    @if(session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
    @if(in_array($assessment->type,['formatif','sumatif'],true) && $objectives->count() > count($completed))
        <section class="card"><h2>Tujuan pembelajaran</h2><p>Tandai TP berikut setelah selesai mempelajarinya untuk membuka asesmen.</p>
        @foreach($objectives as $tp)
            @if(!in_array($tp['id'],$completed,true))
                <form method="post" action="{{ route('student.complete',[$assessment->id,$tp['id']]) }}">
                    @csrf <p>{{ $tp['name'] }}</p><button>Tandai selesai dipelajari</button>
                </form>
            @endif
        @endforeach
        </section>
    @else
        <noscript><p class="notice">Aktifkan JavaScript untuk menyimpan jawaban.</p></noscript>
        <form id="assessment-form" data-url="{{ route('student.save',[$assessment->id],false) }}" data-revision="{{ $revision }}" data-draft-key="akidah-web:{{ $student->id }}:{{ $assessment->id }}" data-home="{{ route('student.web',[],false) }}">
            @foreach($questions as $question)
                @php($value = $answers[$question['id']] ?? null)
                <fieldset class="card" data-question="{{ $question['id'] }}" data-type="{{ $question['type'] }}">
                    <legend>Soal {{ $loop->iteration }} · {{ $question['weight'] }} poin</legend>
                    <p class="text">{{ $question['prompt'] }}</p>
                    @if(in_array($question['type'],['multiple','boolean'],true))
                        @foreach(($question['type'] === 'boolean' ? ['Salah','Benar'] : $question['options']) as $index=>$option)
                            <label class="choice"><input type="radio" name="q-{{ $question['id'] }}" value="{{ $index }}" @checked($value !== null && (int) $value === $index)> {{ $option }}</label>
                        @endforeach
                    @elseif($question['type'] === 'match')
                        @foreach($question['left'] as $index=>$left)
                            <label>{{ $left }} <select><option value="">Pilih pasangan</option>
                                @foreach($question['right'] as $choice=>$right)
                                    <option value="{{ $choice }}" @selected(($value[$index] ?? null) === $choice)>{{ $right }}</option>
                                @endforeach
                            </select></label>
                        @endforeach
                    @elseif($question['type'] === 'essay')
                        <textarea maxlength="5000" rows="5" aria-label="Jawaban soal {{ $loop->iteration }}">{{ $value }}</textarea>
                    @else
                        <input type="text" maxlength="5000" aria-label="Jawaban soal {{ $loop->iteration }}" value="{{ $value }}">
                    @endif
                </fieldset>
            @endforeach
            <div class="card"><p id="save-state" role="status" aria-live="polite">Draf tersimpan di server setelah ada perubahan.</p>
            <button id="submit-assessment" type="submit" disabled>Kumpulkan jawaban</button></div>
        </form>
    @endif
@endif
</main>
</body>
</html>

