<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "=== ALL APPROVED BOOKINGS: whatsapp_sent vs delivery_status breakdown ===\n\n";

$stmt = $pdo->query("
    SELECT b.id, b.full_name, b.tickets_count, b.created_at,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.whatsapp_sent = true) as ws_true,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND (t.whatsapp_sent = false OR t.whatsapp_sent IS NULL)) as ws_false,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'sent') as ds_sent,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'delivered') as ds_delivered,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'read') as ds_read,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'pending') as ds_pending,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'failed') as ds_failed,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND (t.delivery_status IS NULL)) as ds_null
    FROM bookings b
    WHERE b.status = 'approved'
    ORDER BY b.id DESC
    LIMIT 40
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

printf("%-5s| %-15s| %-4s| %-6s| %-6s| %-5s| %-5s| %-5s| %-5s| %-5s| %-5s| %s\n",
    'ID', 'Name', 'Cnt', 'ws=T', 'ws=F', 'sent', 'dlvrd', 'read', 'pend', 'fail', 'null', 'created_at');
echo str_repeat('-', 120)."\n";

foreach ($rows as $r) {
    // Flag rows where ws_false > 0 but (ds_delivered + ds_read) > 0 -- these are the desynced ones
    $desynced = ($r['ws_false'] > 0 && ($r['ds_delivered'] + $r['ds_read']) > 0);
    $flag = $desynced ? ' *** DESYNC' : '';
    printf("%-5s| %-15s| %-4s| %-6s| %-6s| %-5s| %-5s| %-5s| %-5s| %-5s| %-5s| %s%s\n",
        $r['id'], mb_substr($r['full_name'], 0, 12), $r['tickets_count'],
        $r['ws_true'], $r['ws_false'],
        $r['ds_sent'], $r['ds_delivered'], $r['ds_read'],
        $r['ds_pending'], $r['ds_failed'], $r['ds_null'],
        $r['created_at'], $flag);
}

echo "\n=== TOTAL DESYNC COUNT ===\n";
$stmt = $pdo->query("
    SELECT COUNT(DISTINCT t.booking_id) as affected_bookings, COUNT(*) as affected_tickets
    FROM tickets t
    JOIN bookings b ON b.id = t.booking_id
    WHERE b.status = 'approved'
      AND (t.whatsapp_sent = false OR t.whatsapp_sent IS NULL)
      AND t.delivery_status IN ('delivered', 'read')
");
$total = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Bookings with desync: {$total['affected_bookings']}\n";
echo "Tickets with desync: {$total['affected_tickets']}\n";

echo "\n=== SAMPLE DESYNCED TICKETS (delivery_status=read but whatsapp_sent=false) ===\n";
$stmt = $pdo->query("
    SELECT t.id, t.booking_id, t.whatsapp_sent, t.delivery_status, t.wamid, b.created_at
    FROM tickets t
    JOIN bookings b ON b.id = t.booking_id
    WHERE b.status = 'approved'
      AND (t.whatsapp_sent = false OR t.whatsapp_sent IS NULL)
      AND t.delivery_status IN ('delivered', 'read')
    ORDER BY t.id DESC
    LIMIT 20
");
$desynced = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($desynced as $d) {
    echo "Ticket {$d['id']} | booking={$d['booking_id']} | ws={$d['whatsapp_sent']} | ds={$d['delivery_status']} | wamid=".($d['wamid'] ?? 'NULL')." | created={$d['created_at']}\n";
}

echo "\n=== BOOKINGS WHERE ws_true > 0 (the 'working' ones) - check delivered vs read ===\n";
$stmt = $pdo->query("
    SELECT t.id, t.booking_id, t.whatsapp_sent, t.delivery_status, t.wamid
    FROM tickets t
    JOIN bookings b ON b.id = t.booking_id
    WHERE b.status = 'approved'
      AND t.whatsapp_sent = true
    ORDER BY t.id DESC
    LIMIT 20
");
$working = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($working as $w) {
    echo "Ticket {$w['id']} | booking={$w['booking_id']} | ws=true | ds={$w['delivery_status']} | wamid=".($w['wamid'] ?? 'NULL')."\n";
}
