<?php
require 'config.php';
need_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond('405', 'Use POST.', [], 405);

$samples = [
    ['Aarav Sharma',    'aarav.sharma@roster.io',    'manager', 'active',   'Engineering', 'Engineering Manager',    '+91 98250 11201', 1],
    ['Priya Patel',     'priya.patel@roster.io',     'user',    'active',   'Engineering', 'Senior PHP Developer',   '+91 98250 11202', 2],
    ['Rohan Verma',     'rohan.verma@roster.io',     'user',    'active',   'Product',     'Product Analyst',        '+91 98250 11203', 3],
    ['Ananya Iyer',     'ananya.iyer@roster.io',     'manager', 'active',   'Design',      'Lead UI/UX Designer',    '+91 98250 11204', 4],
    ['Kabir Mehta',     'kabir.mehta@roster.io',     'user',    'active',   'Engineering', 'Frontend Developer',     '+91 98250 11205', 2],
    ['Sneha Nair',      'sneha.nair@roster.io',      'user',    'active',   'HR',          'Talent Acquisition',     '+91 98250 11206', 5],
    ['Vikram Desai',    'vikram.desai@roster.io',    'manager', 'active',   'Operations',  'Security Lead',           '+91 98250 11207', 6],
    ['Meera Joshi',     'meera.joshi@roster.io',     'user',    'inactive', 'Finance',     'Financial Controller',   '+91 98250 11208', 4],
    ['Devansh Kapoor',  'devansh.kapoor@roster.io',  'user',    'active',   'Engineering', 'QA Automation Engineer', '+91 98250 11209', 1],
    ['Ishita Kulkarni', 'ishita.kulkarni@roster.io', 'user',    'active',   'Product',     'Growth Strategist',      '+91 98250 11210', 0],
    ['Siddharth Rao',   'siddharth.rao@roster.io',   'user',    'inactive', 'Operations',  'Support Specialist',     '+91 98250 11211', 5],
    ['Neha Gupta',      'neha.gupta@roster.io',      'manager', 'active',   'Finance',     'Finance Manager',        '+91 98250 11212', 0],
];

$hash = password_hash('Demo@1234', PASSWORD_DEFAULT);
$added = 0;

foreach ($samples as $row) {
    $s = q('SELECT id FROM user_det WHERE email=?', 's', $row[1]);
    mysqli_stmt_store_result($s);
    if (mysqli_stmt_num_rows($s)) continue;

    $created = date('Y-m-d H:i:s', strtotime("-{$row[7]} days -" . rand(1, 10) . " hours"));
    q(
        'INSERT INTO user_det (username,email,password,role,status,department,job_title,phone,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        'sssssssss',
        $row[0], $row[1], $hash, $row[2], $row[3], $row[4], $row[5], $row[6], $created
    );
    $added++;
}

log_audit('DEMO_SEEDED', "$added sample user(s)", 'Loaded demo dataset (default password: Demo@1234)');
respond('000', $added ? "$added sample users added (password: Demo@1234)." : 'Demo users are already present.');
