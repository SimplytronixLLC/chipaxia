<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_articles', function (Blueprint $t) {
            $t->id();
            $t->string('title', 180);
            $t->string('category', 80);
            $t->string('audience', 20);
            $t->text('body');
            $t->string('destination', 80)->nullable();
            $t->boolean('published')->default(false);
            $t->timestamps();
            $t->index(['published', 'audience']);
        });
        $rows = [
            ['Submit a sourcing request', 'Sourcing', 'all', 'Open Submit RFQ, enter the part number, manufacturer and quantity, then submit. Track your request under Sourcing Requests.', '/rfq'],
            ['Search for replacement parts', 'Sourcing', 'all', 'Open Drop-In Replacements and search the original part number. Verify specifications and suitability before ordering.', '/replacements'],
            ['Account approval and access', 'Account', 'all', 'Verify your email. Vendor stock tools require an approved distributor or stockist account. Contact support if approval or access is unclear.', '/support/tickets/create'],
            ['Upload vendor inventory', 'Inventory', 'vendor', 'Open My Stock to submit inventory or import a stock file. Enter accurate quantities and condition. Unpriced submissions may be reviewed internally.', '/my-stock'],
            ['Vendor quotations and offers', 'Vendor', 'vendor', 'Open Vendor Network to review invitations and submit offers. Commercial quotations use USD.', '/vendor'],
            ['Vendor orders and shipping', 'Orders', 'vendor', 'Open Vendor Orders to review assigned orders and update permitted fulfillment information.', '/vendor/orders'],
            ['Vendor finance and payments', 'Finance', 'vendor', 'Open Vendor Finance to review recorded financial information. Contact support for discrepancies.', '/vendor/finance'],
            ['Track quotations and sourcing requests', 'Quotations', 'all', 'Open Sourcing Requests and select your request to review available updates and quotations.', '/requests'],
            ['Manage support tickets', 'Support', 'all', 'Open My Support Tickets to view replies, attach permitted files, and close resolved tickets or reopen them if needed.', '/support/tickets'],
            ['Administrator support workflow', 'Support', 'admin', 'Open Support Tickets in the admin console. Assign tickets, set priority, reply publicly or add confidential internal notes, and resolve tickets.', '/admin/support'],
        ];
        foreach ($rows as [$title,$category,$audience,$body,$destination]) {
            DB::table('help_articles')->insert(compact('title', 'category', 'audience', 'body', 'destination') + ['published' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
    }
};
