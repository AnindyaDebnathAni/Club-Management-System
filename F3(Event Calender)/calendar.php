<?php
declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/calendar_guard.php';
require_once __DIR__ . '/calendar_lib.php';

$user = cal_require_page_login();
$isOca = cal_is_oca($user);

$validated = cal_validate_month_year($_GET['month'] ?? null, $_GET['year'] ?? null);
$initialMonth = $validated['ok'] ? $validated['month'] : (int) date('n');
$initialYear = $validated['ok'] ? $validated['year'] : (int) date('Y');
$initialParamError = $validated['ok'] ? '' : $validated['error'];

cal_render_header('Event Calendar', 'calendar');
?>
<div class="card">
  <div class="page-head">
    <div>
      <h1>Upcoming Event Calendar</h1>
      <p class="muted">
        <?php if ($isOca): ?>
          Showing all upcoming <strong>Approved</strong> events and <strong>Pending</strong> event proposals across clubs. Venue/time clash warnings are <strong>advisory only</strong>.
        <?php else: ?>
          Showing all upcoming <strong>Approved</strong> campus events and your own club's <strong>Pending</strong> proposals. Past, rejected, cancelled, and completed events are excluded from this default view.
        <?php endif; ?>
      </p>
    </div>
    <div class="cal-controls" role="group" aria-label="Calendar month navigation">
      <button type="button" id="prevMonthBtn" class="btn btn-primary btn-sm" aria-label="Previous month">&laquo; Previous</button>
      <button type="button" id="todayBtn" class="btn btn-sm">Today</button>
      <button type="button" id="nextMonthBtn" class="btn btn-primary btn-sm" aria-label="Next month">Next &raquo;</button>
    </div>
  </div>

  <?php if ($initialParamError !== ''): ?>
    <div class="alert alert-warning" role="alert"><?php echo cal_e($initialParamError . ' Showing the current month instead.'); ?></div>
  <?php endif; ?>

  <div class="cal-heading-row">
    <h2 id="monthYearHeading" aria-live="polite">Loading...</h2>
    <div class="summary-chips" id="summaryChips"></div>
  </div>

  <div class="legend" aria-label="Event status legend">
    <span class="badge badge-Approved">[Approved]</span>
    <span class="badge badge-Pending">[Pending]</span>
    <span class="badge badge-clash">[Same-Venue Clash]</span>
    <span class="badge badge-incomplete">[Check Incomplete]</span>
    <span class="badge badge-overlap">[Other Venue Overlap]</span>
  </div>

  <div id="calendarNotice" class="alert alert-error" style="display:none;" role="alert"></div>
  <div id="calendarLoading" class="loading-box" style="display:none;" aria-live="polite">Loading calendar events...</div>
  <div id="clashSummaryPanel" class="clash-panel" style="display:none;"></div>
  <div id="emptyStateBox" class="alert alert-info" style="display:none;"></div>

  <div id="calendarWrapper" class="calendar-wrap">
    <div id="calendarGrid" class="calendar" role="grid" aria-label="Monthly event calendar"
         data-init-month="<?php echo $initialMonth; ?>"
         data-init-year="<?php echo $initialYear; ?>"></div>
  </div>

  <p class="muted small" style="margin-top:12px; margin-bottom:0;">
    Timezone: <code><?php echo cal_e(date_default_timezone_get()); ?></code> &middot;
    Note: Clash checks compare exact normalized venue names and time intervals (<code>start_A &lt; end_B AND start_B &lt; end_A</code>). Back-to-back events (e.g., 10:00&ndash;12:00 and 12:00&ndash;14:00) do not clash. Missing venue or time values are flagged as <em>Check Incomplete</em>.
  </p>
</div>

<!-- Accessible Event Detail Modal -->
<div id="eventModalBackdrop" class="modal-backdrop" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal-card">
    <div class="modal-head">
      <h2 id="modalTitle" style="margin:0;">Event Details</h2>
      <button type="button" id="modalCloseBtn" class="btn btn-sm" aria-label="Close details dialog">Close &times;</button>
    </div>
    <div id="modalBody" class="modal-body"></div>
    <div class="modal-foot">
      <a id="modalFullPageLink" class="btn btn-primary btn-sm" href="event_detail.php">Open Full Detail Page</a>
      <button type="button" id="modalCloseBtn2" class="btn btn-sm">Close</button>
    </div>
  </div>
</div>

<script src="assets/calendar.js"></script>
<?php
cal_render_footer();
