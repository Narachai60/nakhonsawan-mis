<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AppointmentAuditLogger;
use Illuminate\Console\Command;

class VerifyAppointmentAuditCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appt:audit-verify';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify the cryptographic hash chain integrity of mis_appt_audit_logs';

    public function handle(): int
    {
        $result = AppointmentAuditLogger::verifyChain();

        if ($result['ok']) {
            $this->info(sprintf(
                'OK: Appointment audit log chain verified (%d entries checked).',
                $result['checked']
            ));

            return self::SUCCESS;
        }

        $this->error(sprintf(
            'FAILED: Appointment audit log chain broken at id=%s (checked=%d, reason=%s).',
            $result['broken_id'] !== null ? (string) $result['broken_id'] : 'none',
            $result['checked'],
            (string) ($result['reason'] ?? 'unknown')
        ));

        return self::FAILURE;
    }
}
