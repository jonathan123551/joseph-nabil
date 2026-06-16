<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use Illuminate\Console\Command;

class BackfillWhatsAppSentCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tickets:backfill-whatsapp-sent {--execute : Actually update the records. Without this flag, it performs a dry run.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfills whatsapp_sent to true for tickets that have a delivery_status of delivered or read but have whatsapp_sent=false/null.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Starting audit for desynced tickets...');

        // Target: delivery_status IN ('delivered', 'read') AND (whatsapp_sent = false OR whatsapp_sent IS NULL)
        $query = Ticket::whereIn('delivery_status', ['delivered', 'read'])
            ->where(function ($q) {
                $q->where('whatsapp_sent', false)
                    ->orWhereNull('whatsapp_sent');
            });

        $count = $query->count();

        if ($count === 0) {
            $this->info('No desynced tickets found. Everything is up to date.');

            return Command::SUCCESS;
        }

        $this->warn("Found {$count} tickets with delivery_status='delivered'/'read' but missing whatsapp_sent=true.");

        if (! $this->option('execute')) {
            $this->info('This is a DRY RUN. No changes were made.');
            $this->info('To execute the update, run: php artisan tickets:backfill-whatsapp-sent --execute');

            return Command::SUCCESS;
        }

        $this->info('Executing backfill...');

        $updated = $query->update(['whatsapp_sent' => true]);

        $this->info("Successfully backfilled {$updated} tickets.");

        return Command::SUCCESS;
    }
}
