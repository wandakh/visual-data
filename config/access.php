<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Jam Akses Operasional Karyawan
    |--------------------------------------------------------------------------
    | Karyawan non-admin hanya diizinkan mengakses aplikasi dalam rentang jam
    | kerja berikut kecuali memiliki pengajuan lembur yang masih aktif.
    */
    'work_start_hour' => (int) env('ACCESS_WORK_START_HOUR', 7),
    'work_start_minute' => (int) env('ACCESS_WORK_START_MINUTE', 0),
    'work_end_hour' => (int) env('ACCESS_WORK_END_HOUR', 18),
    'work_end_minute' => (int) env('ACCESS_WORK_END_MINUTE', 0),

    /*
    |--------------------------------------------------------------------------
    | Peringatan Auto-Logout (menit sebelum batas akses habis)
    |--------------------------------------------------------------------------
    */
    'warning_before_minutes' => (int) env('ACCESS_WARNING_BEFORE_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Mode Persetujuan Lembur
    |--------------------------------------------------------------------------
    | false = self-service (langsung disetujui & tercatat di audit log)
    | true  = butuh persetujuan Admin sebelum akses lembur aktif
    */
    'overtime_requires_approval' => (bool) env('ACCESS_OVERTIME_REQUIRES_APPROVAL', false),
];
