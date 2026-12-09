ปรับทุกหน้าของ Laravel MIS ให้รองรับมือถือ — 10 ตุลาคม 2569

แพ็กเกจนี้มีไฟล์ฉบับเต็มที่แก้ไข 25 ไฟล์ สำหรับโปรเจกต์เดิม
สำรองไฟล์เดิมก่อน แล้วคัดลอก public และ resources ทับโดยรักษาโครงสร้างโฟลเดอร์
จากโฟลเดอร์ Laravel รัน php artisan view:clear แล้วรีเฟรชหน้าเว็บเพื่อโหลดไฟล์ใหม่
ต้องคัดลอก CSS และ JS ส่วนกลางด้วย ไม่ใช่เฉพาะ Blade

สิ่งที่ปรับ
- เมนูมือถือและพื้นที่เนื้อหาของ layout หลัก รวมถึง layout เดิม
- จัดการ์ด ตัวกรอง ปุ่ม และกราฟตามขนาดหน้าจอ
- ตารางกว้างเลื่อนภายในกรอบ พร้อมข้อความบอกวิธีเลื่อน ไม่ดันทั้งหน้า
- รองรับตารางที่เพิ่มภายหลังและการปรับขนาดกราฟ
- ปฏิทินไม่ล้นจอเล็กหรือแนวนอน ปุ่มไม่ทับช่องวันที่
- หน้า OPD, IPD, ER, Refer, Telemedicine, Lab, แผนที่, เวลารอคอย, E-Learning และหน้าบัญชีผู้ใช้
- รวม Dashboard ฉบับปรับมือถือจากงานก่อนหน้า
- คงรูปแบบพิมพ์รายงาน OPD A4 แผ่นเดียว

การตรวจสอบ
- ตรวจรูปแบบ 26 แม่แบบที่ความกว้าง 320, 390, 768, 1024, 1440 พิกเซล ด้วยข้อมูลทดสอบในชุดทดสอบเท่านั้น
- ทดสอบ Chart.js, DataTables, ค้นหาตาราง, เมนู และปฏิทิน
- ทดสอบ Dashboard พร้อมผัง 3D ขนาด 320–1920 พิกเซล
- ทดสอบรายงาน OPD และการพิมพ์ A4 หนึ่งหน้า รวมกรณีข้อมูลว่าง/จำนวนมาก
- ตรวจ syntax JavaScript และ PHP รวมบล็อก PHP ใน Blade

ข้อจำกัด
เครื่องนี้ไม่มี vendor ของ Laravel และไม่ได้เชื่อมฐานข้อมูลโรงพยาบาล จึงยังไม่ได้ตรวจเส้นทางและข้อมูลจริงบนเซิร์ฟเวอร์
ชุดต้นฉบับไม่มีไฟล์ธีม Architect บางส่วน การตรวจหน้าธีมเก่าใช้โครงสร้างจำลองประกอบ Bootstrap ต้องตรวจธีมจริงหลังติดตั้ง
E-Learning ปรับกรอบแสดงผลและปุ่มเปิดระบบได้ แต่เนื้อหาใน iframe ของเว็บภายนอกขึ้นกับเว็บต้นทาง
ไม่ได้เปลี่ยน Query, Controller, schema หรือข้อมูลผู้ป่วย และยังไม่ได้นำขึ้นเซิร์ฟเวอร์

รายการไฟล์
resources/views/layouts/app.blade.php
resources/views/layouts/theme.blade.php
resources/views/livewire/layouts/base.blade.php
resources/views/opd/index.blade.php
resources/views/opd/op-voice.blade.php
resources/views/opd/disease-rank.blade.php
resources/views/ipd/index.blade.php
resources/views/ipd/death.blade.php
resources/views/ipd/disease-rank.blade.php
resources/views/er/index.blade.php
resources/views/refer/index.blade.php
resources/views/telemedicine/index.blade.php
resources/views/lab/annual-order.blade.php
resources/views/lab/outlab.blade.php
resources/views/health-map/index.blade.php
resources/views/waiting-time/dashboard.blade.php
resources/views/ln/dashboard.blade.php
resources/views/auth/verify.blade.php
resources/views/auth/passwords/confirm.blade.php
resources/views/auth/passwords/email.blade.php
resources/views/auth/passwords/reset.blade.php
public/css/mis-responsive.css
public/js/mis-responsive.js
resources/views/dashboard.blade.php
resources/views/components/thai-datepicker-global.blade.php
