<?php
require_once __DIR__ . '/includes/header.php';

try {
    $status_filter = $_GET['status'] ?? '';
    $sql = "SELECT id, title, start_time, end_time, status FROM elections WHERE status != 'archived'";
    $params = [];
    if ($status_filter && in_array($status_filter, ['draft', 'upcoming', 'active', 'closed', 'archived'])) {
        $sql = "SELECT id, title, start_time, end_time, status FROM elections WHERE status = ?";
        $params[] = $status_filter;
    }
    // Fetch all elections for calendar view
    $calendar_stmt = $pdo->prepare($sql);
    $calendar_stmt->execute($params);
    $calendar_elections = $calendar_stmt->fetchAll();
} catch (PDOException $e) {
    $calendar_elections = [];
    set_message('danger', 'Could not fetch election data for calendar: ' . $e->getMessage());
}

// Prepare calendar data
$calendar_events = [];
foreach ($calendar_elections as $election) {
    $color = '#6c757d'; // default grey
    if ($election['status'] === 'active') {
        $color = '#198754'; // green
    } elseif ($election['status'] === 'upcoming') {
        $color = '#ffc107'; // warning
    } elseif ($election['status'] === 'draft') {
        $color = '#adb5bd'; // light grey
    } elseif ($election['status'] === 'archived') {
        $color = '#343a40'; // dark
    }
    $calendar_events[] = [
        'id' => $election['id'],
        'title' => $election['title'],
        'start' => $election['start_time'],
        'end' => $election['end_time'],
        'url' => 'view_election.php?id=' . $election['id'],
        'color' => $color
    ];
}
$calendar_events_json = json_encode($calendar_events);
?>

<style>
@media print {
  body {
    background-color: #fff !important; /* Ensure white background for printing */
  }
  #sidebar-wrapper, 
  #page-content-wrapper .navbar, 
  .content-header,
  .btn {
    display: none !important;
  }
  #page-content-wrapper {
    margin: 0 !important;
    padding: 0 !important;
  }
  .content {
    padding: 0 !important;
    margin: 0 !important;
  }
  .card {
    border: none !important;
    box-shadow: none !important;
  }
}
</style>

<div class="content-header animate-fade-in-up">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2><i class="fas fa-calendar-alt me-2"></i>Election Calendar</h2>
            <p class="text-muted">Visualize and manage the election schedule. Drag and drop events to reschedule them.</p>
        </div>
        <div>
            <div class="btn-group">
                <a href="calendar.php" class="btn btn-outline-secondary <?php echo empty($status_filter) ? 'active' : ''; ?>">All</a>
                <a href="calendar.php?status=draft" class="btn btn-outline-secondary <?php echo $status_filter == 'draft' ? 'active' : ''; ?>">Draft</a>
                <a href="calendar.php?status=upcoming" class="btn btn-outline-secondary <?php echo $status_filter == 'upcoming' ? 'active' : ''; ?>">Upcoming</a>
                <a href="calendar.php?status=active" class="btn btn-outline-secondary <?php echo $status_filter == 'active' ? 'active' : ''; ?>">Active</a>
                <a href="calendar.php?status=closed" class="btn btn-outline-secondary <?php echo $status_filter == 'closed' ? 'active' : ''; ?>">Closed</a>
                <a href="calendar.php?status=archived" class="btn btn-outline-dark <?php echo $status_filter == 'archived' ? 'active' : ''; ?>">Archived</a>
            </div>
            <a href="export_ical.php?status=<?php echo urlencode($status_filter); ?>" class="btn btn-outline-success ms-2"><i class="fas fa-file-export me-1"></i> Export iCal</a>
            <button onclick="window.print();" class="btn btn-outline-primary ms-2"><i class="fas fa-print me-1"></i> Print</button>
        </div>
    </div>
    <div class="mt-3 d-flex justify-content-start gap-3 small text-muted align-items-center">
        <strong>Legend:</strong>
        <span><i class="fas fa-circle text-success"></i> Active</span>
        <span><i class="fas fa-circle text-warning"></i> Upcoming</span>
        <span><i class="fas fa-circle text-secondary"></i> Closed</span>
        <span><i class="fas fa-circle" style="color: #adb5bd;"></i> Draft</span>
        <span><i class="fas fa-circle text-dark"></i> Archived</span>
    </div>
</div>

<section class="content animate-fade-in-up delay-100">
    <div class="card shadow-sm">
        <div class="card-body">
            <div id="calendar"></div>
        </div>
    </div>
</section>

<!-- FullCalendar JS -->
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  var calendarEl = document.getElementById('calendar');
  if (calendarEl) {
      var calendar = new FullCalendar.Calendar(calendarEl, {
        editable: true,
        initialView: 'dayGridMonth',
        headerToolbar: {
          left: 'prev,next today',
          center: 'title',
          right: 'dayGridMonth,timeGridWeek,listWeek'
        },
        events: <?php echo $calendar_events_json; ?>,
        eventTimeFormat: { hour: 'numeric', minute: '2-digit', meridiem: 'short' },
        eventDrop: function(info) {
            // Prevent the click event from firing when a drop occurs
            info.jsEvent.preventDefault(); 

            if (!confirm("Are you sure you want to reschedule this election?")) {
                info.revert();
                return;
            }

            const event = info.event;
            const newStart = event.start.toISOString().slice(0, 19).replace('T', ' ');
            const newEnd = event.end ? event.end.toISOString().slice(0, 19).replace('T', ' ') : newStart;

            fetch('update_election_schedule.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: event.id,
                    start: newStart,
                    end: newEnd,
                    csrf_token: '<?php echo generate_csrf_token(); ?>'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status !== 'success') {
                    alert('Could not reschedule: ' + data.message);
                    info.revert();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating the schedule.');
                info.revert();
            });
        }
      });
      calendar.render();
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>