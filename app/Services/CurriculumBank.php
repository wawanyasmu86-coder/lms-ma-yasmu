<?php

namespace App\Services;

final class CurriculumBank
{
    public const TEMPLATES = [
        'Menjelaskan'=>['Menyebutkan pengertian atau gagasan utama tentang {topik}.','Menguraikan unsur atau ciri utama {topik}.','Menjelaskan fungsi atau makna {topik} dalam konteks yang dipelajari.','Memberikan contoh penerapan {topik}.'],
        'Mengidentifikasi'=>['Menemukan ciri atau unsur {topik} pada sumber yang dipelajari.','Memilah contoh dan bukan contoh {topik} dengan alasan yang sesuai.'],
        'Membandingkan'=>['Menetapkan aspek yang digunakan untuk membandingkan {topik}.','Menguraikan persamaan dan perbedaan {topik} berdasarkan aspek tersebut.'],
        'Menganalisis'=>['Mengidentifikasi unsur dan informasi yang relevan dengan {topik}.','Menghubungkan bukti dengan sebab, akibat, atau makna {topik}.','Menyusun simpulan tentang {topik} berdasarkan alasan yang dapat diperiksa.'],
        'Menerapkan'=>['Memilih prinsip yang sesuai dengan situasi terkait {topik}.','Menunjukkan penerapan {topik} pada contoh situasi dan menjelaskan alasannya.'],
        'Mengevaluasi'=>['Menetapkan kriteria penilaian yang relevan untuk {topik}.','Memberikan pertimbangan mengenai {topik} disertai bukti atau alasan.'],
        'Menyusun'=>['Menentukan unsur yang diperlukan dalam penyusunan {topik}.','Menghasilkan susunan {topik} yang runtut dan sesuai dengan kriteria.'],
        'Merefleksikan'=>['Menguraikan pengalaman atau sikap yang relevan dengan {topik}.','Menetapkan satu tindak lanjut yang dapat dilakukan dan diamati.'],
    ];

    public static function catalog(): array
    {
        $rows = [];
        $domains = ['C'=>'Kognitif','A'=>'Afektif','P'=>'Psikomotor'];
        foreach (config('kko') as $level => $verbs) {
            foreach ($verbs as $verb) $rows[] = ['verb'=>$verb,'level'=>$level,'domain'=>$domains[$level[0]]];
        }
        return $rows;
    }

    public static function indicators(string $verb, string $topic): array
    {
        $templates = self::TEMPLATES[$verb] ?? [
            $verb.' {topik} pada situasi yang diberikan dengan langkah atau alasan yang dapat diamati.',
            'Menunjukkan bukti hasil belajar terkait {topik} melalui contoh atau unjuk kerja yang sesuai.',
        ];
        return array_map(fn ($text) => str_replace('{topik}', $topic, $text), $templates);
    }
}
