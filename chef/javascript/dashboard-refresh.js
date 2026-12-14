// =====================================
// CHEF DASHBOARD SMART AUTO REFRESH
// =====================================

document.addEventListener("DOMContentLoaded", function () {
  // Track the last user interaction
  let lastActivity = Date.now();

  // Wait 60 seconds without activity before refreshing
  const idleTime = 60000;

  // Detect user activity
  const activityEvents = [
    "mousemove",
    "mousedown",
    "keydown",
    "scroll",
    "touchstart",
    "click",
  ];

  activityEvents.forEach(function (event) {
    document.addEventListener(
      event,
      function () {
        lastActivity = Date.now();
      },
      { passive: true },
    );
  });

  // Check every 10 seconds
  setInterval(function () {
    const currentTime = Date.now();

    const inactiveTime = currentTime - lastActivity;

    // Refresh only when the dashboard is visible
    // and the user has been inactive for 60 seconds
    if (document.visibilityState === "visible" && inactiveTime >= idleTime) {
      window.location.reload();
    }
  }, 10000);
});
