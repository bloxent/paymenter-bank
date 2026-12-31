<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        NotificationTemplate::firstOrNew(['key' => 'bxbank_less'])->forceFill(['subject' => 'A part of your bill is still open', 'body' => "# Thank you for your transfer\n\n**{{ \$came }}** arrived. **{{ \$open }}** of this bill is still open.\n\nPlease send the rest with the same reference: **{{ \$code }}**\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ \$url }}\">\nOpen the bill\n</a>\n</div>", 'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => 'A part of your bill is still open', 'in_app_body' => '{{ $came }} arrived, {{ $open }} is still open.', 'in_app_url' => '{{ $url }}', 'edit_preference_message' => 'Tell me when only a part of a transfer arrived'])->save();
        Schema::create('ext_bloxent_bank_sent', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('at');
        });
        Schema::create('ext_bloxent_bank_lines', function (Blueprint $table): void {
            $table->id();
            $table->string('hash', 64)->unique();
            $table->date('day')->nullable();
            $table->decimal('amount', 17, 2);
            $table->string('currency', 3);
            $table->string('name', 200)->nullable();
            $table->string('iban', 40)->nullable();
            $table->text('text')->nullable();
            $table->string('state', 10)->default('open');
            $table->string('why', 20)->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->decimal('over', 17, 2)->default(0);
            $table->timestamps();
            $table->index('state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_bloxent_bank_lines');
        Schema::dropIfExists('ext_bloxent_bank_sent');
        NotificationTemplate::where('key', 'bxbank_less')->delete();
    }
};
