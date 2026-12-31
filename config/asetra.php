<?php

// Senarai tetap sistem. Nama dalam English ialah kunci terjemahan.
return [
    // jenis peranti: nama, kumpulan, awalan nombor, usia guna (tahun)
    'kinds' => [
        'laptop' => ['Laptop', 'computer', 'PC', 5], 'pc' => ['PC', 'computer', 'PC', 5], 'telefon' => ['Phone', 'mobile', 'TB', 4], 'tablet' => ['Tablet', 'mobile', 'TB', 4],
        'router' => ['Router', 'network', 'RG', 6], 'pelayan' => ['Server', 'network', 'RG', 6], 'skrin' => ['Screen', 'office', 'PJ', 6], 'pencetak' => ['Printer', 'office', 'PJ', 6],
        'projektor' => ['Projector', 'office', 'PJ', 6], 'papan' => ['Keyboard', 'office', 'PJ', 6],
    ],
    // kumpulan: nama, warna latar, lukisan, warna carta
    'groups' => [
        'computer' => ['Computers', 'blue', 'laptop', 'c1'], 'mobile' => ['Phones and tablets', 'orange', 'telefon', 'c2'],
        'network' => ['Network', 'green', 'router', 'c3'], 'office' => ['Office devices', 'violet', 'skrin', 'c4'],
    ],
    // kategori alat tulis: nama dan lukisan yang sesuai
    'shelves' => [
        'paper' => ['Paper', ['kertas', 'buku', 'nota']], 'writing' => ['Writing tools', ['pen', 'marker']], 'files' => ['Files and storage', ['fail', 'sampul', 'kotak']],
        'desk' => ['Desk supplies', ['stapler', 'klip', 'pita', 'gunting']], 'ink' => ['Ink and batteries', ['dakwat', 'bateri']],
    ],
    'units' => ['pcs', 'pens', 'pads', 'reams', 'boxes', 'packs', 'rolls', 'sheets', 'bottles', 'units'],
    // jenis lokasi: nama, lukisan, warna latar
    'places' => [
        'hq' => ['Headquarters', 'b-hq', 'blue'], 'branch' => ['Branch', 'b-caw0', 'green'], 'branch2' => ['Branch', 'b-caw1', 'orange'], 'branch3' => ['Branch', 'b-caw2', 'violet'],
        'shop' => ['Shop or sales office', 'b-sales', 'amber'], 'store' => ['Store room', 'b-stor', 'grey'], 'warehouse' => ['Warehouse', 'b-gudang', 'blue'],
        'training' => ['Training room', 'b-latih', 'violet'], 'counter' => ['Service counter', 'b-kaunter', 'green'], 'server' => ['Server room', 'b-server', 'grey'],
    ],
    'roles' => ['admin' => 'IT admin', 'finance' => 'Finance', 'gm' => 'General manager', 'hod' => 'Head of department', 'branch' => 'Branch manager', 'staff' => 'Staff'],
    'departments' => ['Marketing', 'Accounts', 'Sales', 'Operations', 'IT', 'Human Resources', 'Design', 'Customer Service'],
    'uses' => ['Design', 'Email and documents', 'Security', 'Operating system', 'Communication', 'Accounting', 'Technical drawing', 'Reports', 'Remote support', 'Other'],
    'faces' => ['h0', 'h1', 'h2', 'h3', 'l0', 'l1', 'b0', 'i0', 'i1', 'm0', 'm1', 'm2', 'm3', 'c0', 'c1', 'n0', 'n1', 'x0'],
    'colours' => ['blue' => '#2450E0', 'green' => '#0F7A55', 'purple' => '#6D3FE0', 'red' => '#C4291C', 'orange' => '#B8500B', 'grey' => '#3B4664'],
    // apa yang dibekalkan pembekal: nama, lukisan, warna latar
    'supplies' => ['devices' => ['Devices', 'i-laptop', 'blue'], 'licences' => ['Licences', 'i-lesen', 'orange'], 'repairs' => ['Repairs', 'a-alat', 'violet'], 'stationery' => ['Stationery', 'i-buku', 'green']],
    // urusan yang boleh perlukan kelulusan
    'rules' => [
        'device' => ['Use a device', 'i-laptop', 'blue', ['hod', 'admin']], 'licence' => ['Use a licence', 'i-lesen', 'rose', ['hod', 'finance', 'admin']],
        'stationery' => ['Take stationery', 'i-pen', 'green', ['hod', 'admin']], 'move' => ['Move stock', 'i-kotak', 'amber', ['branch', 'admin']],
    ],
    'trial_days' => (int) env('ASETRA_TRIAL_DAYS', 14),
    // hari selepas tarikh bayar sebelum akaun jadi baca sahaja
    'grace_days' => (int) env('ASETRA_GRACE_DAYS', 14),
    'signup' => (bool) env('ASETRA_SIGNUP', true),
    // ditunjuk pada invois langganan
    'pay_to' => env('ASETRA_PAY_TO', ''),
    'seller' => env('ASETRA_SELLER', ''),
    // gateway bayaran: nama, warna monogram, medan kunci, dan sama ada kunci ujian dipilih sendiri
    'gateways' => [
        'bayarcash' => ['name' => 'Bayarcash', 'hue' => 1, 'test' => true, 'hint' => 'In the Bayarcash menu: Developers, Portals for the Portal Key. Developers, Integration for the other two.', 'fields' => ['account' => 'Portal Key', 'secret' => 'Personal Access Token', 'sign' => 'API Secret Key']],
        'doku' => ['name' => 'senangPay', 'hue' => 0, 'test' => true, 'hint' => 'For accounts on the DOKU dashboard. All three are in Settings, API Keys.', 'fields' => ['account' => 'Client ID', 'secret' => 'API key', 'sign' => 'Secret key']],
        'senangpay' => ['name' => 'senangPay (old)', 'hue' => 0, 'test' => false, 'hint' => 'For older accounts that have a Merchant ID.', 'fields' => ['account' => 'Merchant ID', 'secret' => 'Secret key']],
        'securepay' => ['name' => 'SecurePay', 'hue' => 2, 'test' => true, 'hint' => 'All three are in your SecurePay API credentials.', 'fields' => ['account' => 'UID', 'secret' => 'Auth token', 'sign' => 'Checksum token']],
        'billplz' => ['name' => 'Billplz', 'hue' => 3, 'test' => true, 'hint' => 'X Signature must be turned on in your Billplz account.', 'fields' => ['account' => 'Collection ID', 'secret' => 'Secret key', 'sign' => 'X Signature key']],
        'chip' => ['name' => 'CHIP', 'hue' => 5, 'test' => false, 'hint' => 'In portal.chip-in.asia, open Developers for both.', 'fields' => ['account' => 'Brand ID', 'secret' => 'Secret key']],
    ],
];
