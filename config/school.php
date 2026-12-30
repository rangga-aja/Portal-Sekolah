<?php
/**
 * Konfigurasi Identitas Resmi Sekolah & Master Kompetensi Keahlian
 * SMKS RAKSANA 1 MEDAN (NPSN: 10210788) - Yayasan Pendidikan Raksana
 */

define('SCHOOL_NAME', 'SMKS RAKSANA 1 MEDAN');
define('SCHOOL_SHORT_NAME', 'SMKS Raksana 1 Medan');
define('SCHOOL_FOUNDATION', 'Yayasan Pendidikan Raksana');
define('SCHOOL_NPSN', '10210788');
define('SCHOOL_ACCREDITATION', 'Terakreditasi A');
define('SCHOOL_MOTTO', 'Discipline • Strict Regulation • National Standard');
define('SCHOOL_TAGLINE', 'Build Human Excellent');
define('SCHOOL_ADDRESS', 'Jl. Gajah Mada No. 20, Kel. Petisah Tengah, Kec. Medan Petisah, Kota Medan, Sumatera Utara 20115');
define('SCHOOL_ADDRESS_SHORT', 'Jl. Gajah Mada No. 20, Medan Petisah, Kota Medan 20115');
define('SCHOOL_PHONE', '(061) 4524356');
define('SCHOOL_WHATSAPP', '0831-1697-1968');
define('SCHOOL_EMAIL', 'smkraksana1@gmail.com');
define('SCHOOL_EMAIL_DOMAIN', 'smkraksana1.sch.id');
define('SCHOOL_LOGO', 'assets/img/logo-raksana.png');
define('SCHOOL_FAVICON', 'assets/img/favicon.png');
define('SCHOOL_ACADEMIC_YEAR', '2026/2027');

const SCHOOL_MAJORS = [
    'TKJ'  => 'Teknik Komputer dan Jaringan',
    'TBSM' => 'Teknik dan Bisnis Sepeda Motor',
    'TITL' => 'Teknik Instalasi Tenaga Listrik',
    'TKR'  => 'Teknik Kendaraan Ringan',
];

const SCHOOL_LEVELS = ['X', 'XI', 'XII'];

function getOfficialMajors(): array {
    $out = [];
    foreach (SCHOOL_MAJORS as $code => $name) {
        $out[$code] = [
            'code'  => $code,
            'name'  => $name,
            'label' => $name . ' (' . $code . ')',
        ];
    }
    return $out;
}

function resolveMajorCode(string $input): ?string {
    $clean = strtoupper(trim($input));
    if (isset(SCHOOL_MAJORS[$clean])) {
        return $clean;
    }
    foreach (SCHOOL_MAJORS as $code => $name) {
        if (
            strpos($clean, '(' . $code . ')') !== false ||
            preg_match('/\b' . preg_quote($code, '/') . '\b/', $clean) ||
            stripos($clean, $name) !== false
        ) {
            return $code;
        }
    }
    if (stripos($clean, 'KOMPUTER') !== false && stripos($clean, 'JARINGAN') !== false) {
        return 'TKJ';
    }
    if (stripos($clean, 'SEPEDA MOTOR') !== false) {
        return 'TBSM';
    }
    if (stripos($clean, 'TENAGA LISTRIK') !== false || stripos($clean, 'INSTALASI') !== false) {
        return 'TITL';
    }
    if (stripos($clean, 'KENDARAAN RINGAN') !== false) {
        return 'TKR';
    }
    return null;
}

function formatMajorLabel(string $codeOrLabel): string {
    $code = resolveMajorCode($codeOrLabel);
    if ($code !== null && isset(SCHOOL_MAJORS[$code])) {
        return SCHOOL_MAJORS[$code] . ' (' . $code . ')';
    }
    return trim($codeOrLabel);
}
?>
