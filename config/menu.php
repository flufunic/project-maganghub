<?php

$m = fn (string $grup, string $label, string $url, array $paths) => compact('grup', 'label', 'url', 'paths');

return [
    'approval'             => $m('pimpinan', 'Approval Report Mingguan', '/pimpinan', ['pimpinan', 'pimpinan/laporan*']),
    'checksheet-mingguan'  => $m('pimpinan', 'Check Sheet Mingguan', '/pimpinan/check-sheet', ['pimpinan/check-sheet*']),
    'users'                => $m('pimpinan', 'Manajemen User', '/users', ['users*']),
    'preventif-mesin'      => $m('maintenance', 'Preventif Mesin', '/preventif-mesin', ['preventif-mesin*', 'preventif-divisi*']),
    'schedule-preventif'   => $m('maintenance', 'Schedule Preventif', '/schedule-preventif', ['schedule-preventif*']),
    'checksheet-preventif' => $m('maintenance', 'Checksheet Preventif', '/checksheet-preventif', ['checksheet-preventif*']),
    'laporan-mingguan'     => $m('maintenance', 'Report Mingguan', '/laporan-mingguan', ['laporan-mingguan*']),
    'check-sheet'          => $m('maintenance', 'Check Sheet Prediktif', '/check-sheets', ['check-sheets*', 'check-sheet-pengiriman*', 's/*']),
    'overhaul'             => $m('maintenance', 'Schedule Overhaul', '/overhaul-sc2', ['overhaul-sc2*', 'overhaul-dokumen*']),
    'master-divisi'        => $m('maintenance', 'Kelola Divisi & Line', '/master/divisi', ['master/*']),
    'joken'                => $m('maintenance', 'Joken Mesin', '/joken', ['joken*']),
    'sop-ik'               => $m('maintenance', 'SOP/IK', '/sop-ik', ['sop-ik*']),
    'machines'             => $m('maintenance', 'Daftar Mesin', '/machines', ['machines*']),
    'rrf'                  => $m('maintenance', 'Repair Request Form', '/mtc/rrf/repair-mtc', ['mtc/rrf*']),
    'laporan-mtc'          => $m('maintenance', 'Laporan Problem Mesin', '/mtc/laporan', ['mtc/laporan*']),
    'rrf-approval'         => $m('pimpinan', 'Approval RRF', '/mtc/rrf', ['mtc/rrf/*/verifikasi', 'mtc/rrf/*/kembalikan']),
];
