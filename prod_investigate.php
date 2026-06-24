<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// 1. Recreate the dashboard calculation
$stmt = $pdo->query("
    SELECT 
        b.id,
        b.status as booking_status,
        b.tickets_count,
        (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id) as actual_tickets_count,
        (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.whatsapp_sent = true) as tickets_sent_count,
        (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'failed') as tickets_failed_count,
        (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'pending') as tickets_pending_status_count
    FROM bookings b
    WHERE b.status = 'approved'
");
$approvedBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$bkTickets = 0;
$ticketsSent = 0;
$ticketsFailed = 0;

$undelivered_per_booking = [];

foreach ($approvedBookings as $b) {
    $bkTickets += $b['tickets_count'];
    $ticketsSent += $b['tickets_sent_count'];
    $ticketsFailed += $b['tickets_failed_count'];
    
    $unsent_in_booking = $b['tickets_count'] - $b['tickets_sent_count'];
    if ($unsent_in_booking > 0) {
        $undelivered_per_booking[] = [
            'booking_id' => $b['id'],
            'tickets_count' => $b['tickets_count'],
            'actual_tickets_count' => $b['actual_tickets_count'],
            'tickets_sent_count' => $b['tickets_sent_count'],
            'tickets_failed_count' => $b['tickets_failed_count'],
            'tickets_pending_status_count' => $b['tickets_pending_status_count'],
            'calculated_unsent' => $unsent_in_booking
        ];
    }
}

$undeliveredTicketsCount = max(0, $bkTickets - $ticketsSent);

echo "Dashboard Calculation Recreation:\n";
echo "Total Approved Bookings: " . count($approvedBookings) . "\n";
echo "Total Tickets in Approved Bookings (\$bkTickets): $bkTickets\n";
echo "Total Tickets Sent (\$ticketsSent): $ticketsSent\n";
echo "Calculated Undelivered (\$bkTickets - \$ticketsSent): $undeliveredTicketsCount\n";
echo "Number of Approved Bookings with Unsent Tickets: " . count($undelivered_per_booking) . "\n\n";

// 2. Direct DB query for pending
$stmt2 = $pdo->query("
    SELECT COUNT(*) as pending_tickets_count 
    FROM tickets 
    WHERE whatsapp_sent = false OR whatsapp_sent IS NULL
");
$dbPendingTickets = $stmt2->fetch(PDO::FETCH_ASSOC)['pending_tickets_count'];

$stmt3 = $pdo->query("
    SELECT COUNT(DISTINCT booking_id) as pending_bookings_count 
    FROM tickets 
    WHERE whatsapp_sent = false OR whatsapp_sent IS NULL
");
$dbPendingBookings = $stmt3->fetch(PDO::FETCH_ASSOC)['pending_bookings_count'];

echo "Direct DB Query:\n";
echo "Pending Tickets (whatsapp_sent = false/null): $dbPendingTickets\n";
echo "Pending Bookings (distinct booking_ids with whatsapp_sent = false/null): $dbPendingBookings\n\n";

// 3. Find the discrepancy
echo "Discrepancy Details:\n";
$stmt4 = $pdo->query("
    SELECT t.booking_id, b.status as booking_status, COUNT(t.id) as unsent_count
    FROM tickets t
    JOIN bookings b ON t.booking_id = b.id
    WHERE t.whatsapp_sent = false OR t.whatsapp_sent IS NULL
    GROUP BY t.booking_id, b.status
");
$allPendingInDb = $stmt4->fetchAll(PDO::FETCH_ASSOC);

echo "All bookings in DB with unsent tickets:\n";
foreach ($allPendingInDb as $row) {
    echo "  Booking {$row['booking_id']} (Status: {$row['booking_status']}) - Unsent Tickets: {$row['unsent_count']}\n";
}

echo "\nBookings contributing to the $undeliveredTicketsCount dashboard count:\n";
foreach ($undelivered_per_booking as $row) {
    echo "  Booking {$row['booking_id']} (Status: approved) - tickets_count: {$row['tickets_count']}, actual: {$row['actual_tickets_count']}, sent: {$row['tickets_sent_count']}, failed: {$row['tickets_failed_count']}, pending_status: {$row['tickets_pending_status_count']}, Calculated Unsent: {$row['calculated_unsent']}\n";
}

// 4. Current DB Health
echo "\nCurrent Database Health:\n";
$stmt5 = $pdo->query("
    SELECT delivery_status, whatsapp_sent, COUNT(*) as count
    FROM tickets
    GROUP BY delivery_status, whatsapp_sent
    ORDER BY delivery_status, whatsapp_sent
");
$health = $stmt5->fetchAll(PDO::FETCH_ASSOC);
foreach ($health as $row) {
    $ws = $row['whatsapp_sent'] ? 'true' : 'false';
    echo "  Status: {$row['delivery_status']}, whatsapp_sent: {$ws} -> {$row['count']} tickets\n";
}

// Check distinct bookings for health
$stmt6 = $pdo->query("
    SELECT delivery_status, COUNT(DISTINCT booking_id) as count
    FROM tickets
    GROUP BY delivery_status
");
$healthBookings = $stmt6->fetchAll(PDO::FETCH_ASSOC);
echo "\nDistinct Bookings by delivery_status in tickets:\n";
foreach ($healthBookings as $row) {
    echo "  Status: {$row['delivery_status']} -> {$row['count']} bookings\n";
}
