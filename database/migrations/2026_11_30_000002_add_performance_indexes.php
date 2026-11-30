<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addIndexSafely(string $table, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return;
            }
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($columns, $indexName) {
                $t->index($columns, $indexName);
            });
        } catch (\Throwable) {
            // Index already exists on target schema
        }
    }

    private function dropIndexSafely(string $table, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($indexName) {
                $t->dropIndex($indexName);
            });
        } catch (\Throwable) {
            // Ignore if already absent
        }
    }

    public function up(): void
    {
        // Investors lookup & status filters
        $this->addIndexSafely('investors', ['status'], 'idx_investors_status');
        $this->addIndexSafely('investors', ['user_id', 'status'], 'idx_investors_user_status');

        // Apartments homepage visibility, ordering & filters
        $this->addIndexSafely('apartments', ['is_active', 'is_available', 'is_featured_on_homepage', 'homepage_order'], 'idx_apt_visible_featured');
        $this->addIndexSafely('apartments', ['investor_id', 'is_active'], 'idx_apt_investor_active');
        $this->addIndexSafely('apartments', ['floor_number', 'rooms_count'], 'idx_apt_floor_rooms');

        // Apartment media fast filtering & sorting
        $this->addIndexSafely('apartment_media', ['apartment_id', 'type', 'sort_order'], 'idx_apt_media_type_sort');

        // Bookings date-overlap, status, phone & reception queries
        $this->addIndexSafely('bookings', ['apartment_id', 'status', 'checkin_date', 'checkout_date'], 'idx_bk_apt_status_dates');
        $this->addIndexSafely('bookings', ['status', 'created_at'], 'idx_bk_status_created');
        $this->addIndexSafely('bookings', ['customer_phone'], 'idx_bk_customer_phone');
        $this->addIndexSafely('bookings', ['status', 'reception_checked_in_at', 'reception_checked_out_at'], 'idx_bk_reception_state');

        // Booking receipts pending queue
        $this->addIndexSafely('booking_receipts', ['status', 'created_at'], 'idx_br_status_created');

        // Subscriptions active expiry checks
        $this->addIndexSafely('subscriptions', ['investor_id', 'status', 'end_date'], 'idx_sub_inv_status_end');

        // Wallet transactions reports & investor history
        $this->addIndexSafely('wallet_transactions', ['wallet_id', 'created_at'], 'idx_wt_wallet_created');
        $this->addIndexSafely('wallet_transactions', ['type', 'created_at'], 'idx_wt_type_created');

        // Rental contracts overlap & investor list
        $this->addIndexSafely('rental_contracts', ['apartment_id', 'status', 'start_date', 'end_date'], 'idx_rc_apt_status_dates');
        $this->addIndexSafely('rental_contracts', ['investor_id', 'status'], 'idx_rc_inv_status');

        // Invoices investor & status listing
        $this->addIndexSafely('invoices', ['investor_id', 'created_at'], 'idx_inv_investor_created');
        $this->addIndexSafely('invoices', ['status', 'created_at'], 'idx_inv_status_created');

        // Conversations client/investor/admin lookup & sorting
        $this->addIndexSafely('conversations', ['customer_phone', 'last_message_at'], 'idx_conv_phone_lastmsg');
        $this->addIndexSafely('conversations', ['investor_id', 'last_message_at'], 'idx_conv_inv_lastmsg');
        $this->addIndexSafely('conversations', ['apartment_id', 'customer_phone', 'status'], 'idx_conv_apt_phone_status');

        // Messages unread counters per role (eliminates table scans in withCount)
        $this->addIndexSafely('messages', ['conversation_id', 'sender_type', 'is_read_by_investor'], 'idx_msg_unread_inv');
        $this->addIndexSafely('messages', ['conversation_id', 'sender_type', 'is_read_by_customer'], 'idx_msg_unread_cust');
        $this->addIndexSafely('messages', ['conversation_id', 'is_read_by_admin'], 'idx_msg_unread_adm');

        // Inspections, Audit Logs, Notifications
        $this->addIndexSafely('inspection_requests', ['status', 'created_at'], 'idx_insp_status_created');
        $this->addIndexSafely('audit_logs', ['action', 'created_at'], 'idx_audit_action_created');
        $this->addIndexSafely('notification_logs', ['created_at'], 'idx_notif_created');
    }

    public function down(): void
    {
        $map = [
            'investors' => ['idx_investors_status', 'idx_investors_user_status'],
            'apartments' => ['idx_apt_visible_featured', 'idx_apt_investor_active', 'idx_apt_floor_rooms'],
            'apartment_media' => ['idx_apt_media_type_sort'],
            'bookings' => ['idx_bk_apt_status_dates', 'idx_bk_status_created', 'idx_bk_customer_phone', 'idx_bk_reception_state'],
            'booking_receipts' => ['idx_br_status_created'],
            'subscriptions' => ['idx_sub_inv_status_end'],
            'wallet_transactions' => ['idx_wt_wallet_created', 'idx_wt_type_created'],
            'rental_contracts' => ['idx_rc_apt_status_dates', 'idx_rc_inv_status'],
            'invoices' => ['idx_inv_investor_created', 'idx_inv_status_created'],
            'conversations' => ['idx_conv_phone_lastmsg', 'idx_conv_inv_lastmsg', 'idx_conv_apt_phone_status'],
            'messages' => ['idx_msg_unread_inv', 'idx_msg_unread_cust', 'idx_msg_unread_adm'],
            'inspection_requests' => ['idx_insp_status_created'],
            'audit_logs' => ['idx_audit_action_created'],
            'notification_logs' => ['idx_notif_created'],
        ];

        foreach ($map as $table => $indexes) {
            foreach ($indexes as $idx) {
                $this->dropIndexSafely($table, $idx);
            }
        }
    }
};
