<?php

return [
    // Application MIS database only. Never point at the HOSxP connection.
    'connection' => 'mysql',
    'area' => 'อำเภอแม่วงก์ จังหวัดนครสวรรค์',
    'categories' => [
        'population' => ['title' => 'สุขภาพประชากร', 'description' => 'ข้อมูลเกิด ตาย ประชากร และอายุคาดเฉลี่ย'],
    ],
    'modules' => [
        'le' => ['category' => 'population', 'title' => 'อายุคาดเฉลี่ย (LE)', 'description' => 'บันทึกข้อมูลรายปี ตรวจสอบตารางชีพ และเผยแพร่สรุป', 'route' => 'workspace.le.index'],
    ],
];
