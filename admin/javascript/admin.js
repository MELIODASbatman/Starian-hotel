const notificationButton = document.getElementById("notificationButton");
const notificationDropdown = document.getElementById("notificationDropdown");

if (notificationButton && notificationDropdown) {
  notificationButton.addEventListener("click", function (event) {
    event.stopPropagation();

    const isOpen = !notificationDropdown.hidden;

    notificationDropdown.hidden = isOpen;
    notificationButton.setAttribute("aria-expanded", String(!isOpen));
  });

  // Close when clicking outside
  document.addEventListener("click", function (event) {
    if (
      !notificationDropdown.contains(event.target) &&
      !notificationButton.contains(event.target)
    ) {
      notificationDropdown.hidden = true;
      notificationButton.setAttribute("aria-expanded", "false");
    }
  });

  // Close when pressing Escape
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
      notificationDropdown.hidden = true;
      notificationButton.setAttribute("aria-expanded", "false");
    }
  });
}

const markAllNotificationsForm = document.querySelector("[data-mark-all-notifications]");

if (markAllNotificationsForm) {
  markAllNotificationsForm.addEventListener("submit", async function (event) {
    event.preventDefault();

    const submitButton = markAllNotificationsForm.querySelector('button[type="submit"]');
    const actionMessage = document.getElementById("notificationActionMessage");
    if (!submitButton || !actionMessage || submitButton.disabled) {
      return;
    }

    submitButton.disabled = true;
    actionMessage.textContent = "";

    try {
      const response = await fetch(markAllNotificationsForm.action, {
        method: "POST",
        body: new FormData(markAllNotificationsForm),
        headers: { Accept: "application/json" },
        credentials: "same-origin"
      });
      const result = await response.json();

      if (!response.ok || result.success !== true) {
        throw new Error("The server could not mark notifications as read.");
      }

      const unreadCount = document.querySelector(".notification-dropdown-header span");
      if (unreadCount) {
        unreadCount.textContent = "0 unread";
      }

      if (notificationButton) {
        notificationButton.setAttribute("aria-label", "Notifications");
        const notificationDot = notificationButton.querySelector(".notification-dot");
        if (notificationDot) {
          notificationDot.remove();
        }
      }

      const notificationBody = document.querySelector(".notification-dropdown-body");
      if (notificationBody) {
        const emptyMessage = document.createElement("p");
        emptyMessage.className = "notification-empty";
        emptyMessage.textContent = "You're all caught up!";
        notificationBody.replaceChildren(emptyMessage);
      }

      markAllNotificationsForm.remove();
    } catch (error) {
      actionMessage.textContent = "Unable to mark notifications as read. Please try again.";
      console.error("Mark all notifications request failed.", error);
    } finally {
      if (submitButton.isConnected) {
        submitButton.disabled = false;
      }
    }
  });
}

document.querySelectorAll(".staff-toast").forEach(function (toast) {
  let isDismissing = false;
  let dismissTimer;

  function dismissToast() {
    if (isDismissing) {
      return;
    }

    isDismissing = true;
    window.clearTimeout(dismissTimer);
    toast.classList.add("is-hiding");
    window.setTimeout(function () {
      toast.remove();
    }, 250);
  }

  const dismissButton = toast.querySelector(".staff-toast-dismiss");
  if (dismissButton) {
    dismissButton.addEventListener("click", dismissToast);
  }

  dismissTimer = window.setTimeout(dismissToast, 5000);
});
