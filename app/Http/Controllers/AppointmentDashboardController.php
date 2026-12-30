<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AppointmentAuditLogger;
use App\Services\AppointmentCapacityService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Zero-PII Appointment Availability Dashboard Controller.
 * Serves only aggregate counts per day, clinic, and department.
 */
class AppointmentDashboardController extends Controller
{
    public function index(Request $request, AppointmentCapacityService $capacity)
    {
        $account = $request->attributes->get('appt_staff');
        $staffId = $account ? (int) $account->getKey() : null;
        $tokenTail = (string) $request->attributes->get('appt_session_token_tail', '');

        $tz = new DateTimeZone((string) config('appointments.timezone', 'Asia/Bangkok'));
        $defaultMonth = (new DateTimeImmutable('now', $tz))->format('Y-m');
        $filters = $capacity->getFilterOptions();

        AppointmentAuditLogger::log('appt_view_page', $staffId, $request, [
            'month' => $defaultMonth,
        ], 200, $tokenTail !== '' ? $tokenTail : null);

        return response()->view('appointments.index', [
            'cspNonce' => (string) $request->attributes->get('csp_nonce', ''),
            'windowToken' => (string) $request->session()->get('appt_window_token', ''),
            'staffName' => $account ? (string) $account->display_name : '',
            'maskedCid' => $account ? $account->maskedCid() : '',
            'remainingIdleSec' => (int) $request->attributes->get('appt_remaining_idle', 300),
            'remainingAbsSec' => (int) $request->attributes->get('appt_remaining_absolute', 900),
            'defaultMonth' => $defaultMonth,
            'filters' => $filters,
            'dataUrl' => route('appointments.data'),
            'dayUrl' => route('appointments.day'),
            'lockUrl' => route('appointments.lock'),
            'loginUrl' => route('appointments.login'),
        ]);
    }

    public function monthData(Request $request, AppointmentCapacityService $capacity)
    {
        $tz = new DateTimeZone((string) config('appointments.timezone', 'Asia/Bangkok'));
        $month = trim((string) $request->query('month', (new DateTimeImmutable('now', $tz))->format('Y-m')));
        $clinic = trim((string) $request->query('clinic', ''));
        $depcode = trim((string) $request->query('depcode', ''));

        if (
            !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
            || !preg_match('/^[A-Za-z0-9_-]{0,16}$/', $clinic)
            || !preg_match('/^[A-Za-z0-9_-]{0,16}$/', $depcode)
        ) {
            return response()->json([
                'ok' => false,
                'message' => 'รูปแบบพารามิเตอร์เดือน คลินิก หรือแผนกไม่ถูกต้อง',
            ], 422);
        }

        try {
            $payload = $capacity->getMonthlyCalendar($month, [
                'clinic' => $clinic,
                'depcode' => $depcode,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'message' => 'ช่วงเดือนที่เลือกอยู่นอกขอบเขตที่อนุญาต',
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้ชั่วคราว กรุณาลองใหม่อีกครั้ง',
            ], 503);
        }

        $account = $request->attributes->get('appt_staff');
        $tokenTail = (string) $request->attributes->get('appt_session_token_tail', '');

        AppointmentAuditLogger::log('appt_view_calendar', $account ? (int) $account->getKey() : null, $request, [
            'month' => $month,
            'clinic' => $clinic,
            'depcode' => $depcode,
        ], 200, $tokenTail !== '' ? $tokenTail : null);

        $payload['remaining_idle_sec'] = (int) $request->attributes->get('appt_remaining_idle', 300);
        $payload['remaining_absolute_sec'] = (int) $request->attributes->get('appt_remaining_absolute', 900);

        return response()->json($payload, 200);
    }

    public function dayData(Request $request, AppointmentCapacityService $capacity)
    {
        $date = trim((string) $request->query('date', ''));
        $clinic = trim((string) $request->query('clinic', ''));
        $depcode = trim((string) $request->query('depcode', ''));

        if (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            || !preg_match('/^[A-Za-z0-9_-]{0,16}$/', $clinic)
            || !preg_match('/^[A-Za-z0-9_-]{0,16}$/', $depcode)
        ) {
            return response()->json([
                'ok' => false,
                'message' => 'รูปแบบวันที่ คลินิก หรือแผนกไม่ถูกต้อง',
            ], 422);
        }

        try {
            $payload = $capacity->getDayBreakdown($date, [
                'clinic' => $clinic,
                'depcode' => $depcode,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'message' => 'วันที่ที่เลือกไม่ถูกต้องหรืออยู่นอกขอบเขตที่อนุญาต',
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้ชั่วคราว กรุณาลองใหม่อีกครั้ง',
            ], 503);
        }

        $account = $request->attributes->get('appt_staff');
        $tokenTail = (string) $request->attributes->get('appt_session_token_tail', '');

        AppointmentAuditLogger::log('appt_view_day', $account ? (int) $account->getKey() : null, $request, [
            'date' => $date,
            'clinic' => $clinic,
            'depcode' => $depcode,
        ], 200, $tokenTail !== '' ? $tokenTail : null);

        $payload['remaining_idle_sec'] = (int) $request->attributes->get('appt_remaining_idle', 300);
        $payload['remaining_absolute_sec'] = (int) $request->attributes->get('appt_remaining_absolute', 900);

        return response()->json($payload, 200);
    }
}
