(function () {
  "use strict";

  const STORAGE_KEY = "starian-reception-demo-v1";
  const today = toDateInputValue(new Date());
  const panelNames = {
    dashboard: "Dashboard",
    bookings: "Bookings",
    checkins: "Check-ins",
    checkouts: "Check-outs",
    rooms: "Rooms",
    customers: "Customers",
    payments: "Payments",
    "food-orders": "Food Orders",
    reports: "Reports",
    notifications: "Notifications",
    profile: "My Profile",
    "staff-messages": "Staff Messages",
    "customer-messages": "Customer Messages",
    "reservations-calendar": "Reservations Calendar",
    "guest-requests": "Guest Requests",
    housekeeping: "Housekeeping",
    "invoices-receipts": "Invoices & Receipts",
    "maintenance-requests": "Maintenance Requests",
    "shift-handover": "Shift Handover"
  };
  const pageFiles = {
    dashboard: "index.html",
    bookings: "bookings.html",
    checkins: "checkins.html",
    checkouts: "checkouts.html",
    rooms: "rooms.html",
    customers: "customers.html",
    payments: "payments.html",
    "food-orders": "food-orders.html",
    reports: "reports.html",
    notifications: "notifications.html",
    profile: "profile.html",
    "staff-messages": "staff-messages.html",
    "customer-messages": "customer-messages.html",
    "reservations-calendar": "reservations-calendar.html",
    "guest-requests": "guest-requests.html",
    housekeeping: "housekeeping.html",
    "invoices-receipts": "invoices-receipts.html",
    "maintenance-requests": "maintenance-requests.html",
    "shift-handover": "shift-handover.html"
  };
  const staffThreads = [
    { id: "admin", label: "Admin", role: "admin", initials: "AD", description: "Hotel management" },
    { id: "chef", label: "Chef", role: "chef", initials: "CH", description: "Kitchen team" },
    { id: "waiter", label: "Waiter", role: "waiter", initials: "WT", description: "Dining team" },
    { id: "housekeeping", label: "Housekeeping", role: "housekeeping", initials: "HK", description: "Room care team" },
    { id: "maintenance", label: "Maintenance", role: "maintenance", initials: "MT", description: "Facilities team" }
  ];

  const elements = {
    sidebar: document.getElementById("receptionSidebar"),
    sidebarScrim: document.getElementById("sidebarScrim"),
    mobileMenuButton: document.getElementById("mobileMenuButton"),
    toastRegion: document.getElementById("toastRegion"),
    storageNotice: document.getElementById("storageNotice")
  };

  let state;
  let storageAvailable = true;
  let toastTimer;
  let selectedStaffThread = "admin";
  let selectedCustomerId = null;

  function toDateInputValue(date) {
    const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return localDate.toISOString().slice(0, 10);
  }

  function dateOffset(days) {
    const date = new Date();
    date.setDate(date.getDate() + days);
    return toDateInputValue(date);
  }

  function isoNow() {
    return new Date().toISOString();
  }

  function makeSeedMessages() {
    return [
      { id: "STAFF-DEMO-1", audience: "staff", threadId: "staff:admin", sender: "Admin", senderRole: "admin", recipientRole: "receptionist", text: "Please send me the arrival summary when the front desk is ready.", createdAt: new Date(Date.now() - 6 * 60000).toISOString(), read: false },
      { id: "STAFF-DEMO-2", audience: "staff", threadId: "staff:chef", sender: "Chef", senderRole: "chef", recipientRole: "receptionist", text: "Room 302 has a food order ready for delivery.", createdAt: new Date(Date.now() - 11 * 60000).toISOString(), read: false },
      { id: "STAFF-DEMO-3", audience: "staff", threadId: "staff:waiter", sender: "Waiter", senderRole: "waiter", recipientRole: "receptionist", text: "Could you confirm the guest name for the next room-service order?", createdAt: new Date(Date.now() - 18 * 60000).toISOString(), read: false },
      { id: "CUSTOMER-DEMO-1", audience: "customer", threadId: "customer:501", sender: "Miriam Njeri", senderRole: "customer", recipientRole: "admin", text: "Hello, could I request a late checkout tomorrow?", createdAt: new Date(Date.now() - 22 * 60000).toISOString(), read: false },
      { id: "CUSTOMER-DEMO-2", audience: "customer", threadId: "customer:502", sender: "Daniel Otieno", senderRole: "customer", recipientRole: "admin", text: "Could you please resend my payment receipt?", createdAt: new Date(Date.now() - 35 * 60000).toISOString(), read: false }
    ];
  }

  function makeSeedState() {
    return {
      version: 1,
      receptionist: {
        id: "RCP-01",
        name: "Faith Njeri",
        email: "frontdesk@starianhotel.example"
      },
      rooms: [
        { id: 101, number: "101", category: "standard", name: "Standard Room", pricePerNight: 4500, status: "reserved" },
        { id: 102, number: "102", category: "standard", name: "Standard Room", pricePerNight: 4500, status: "reserved" },
        { id: 103, number: "103", category: "standard", name: "Standard Room", pricePerNight: 4500, status: "available" },
        { id: 201, number: "201", category: "deluxe", name: "Deluxe Room", pricePerNight: 6500, status: "reserved" },
        { id: 202, number: "202", category: "deluxe", name: "Deluxe Room", pricePerNight: 6500, status: "maintenance" },
        { id: 301, number: "301", category: "executive", name: "Executive Room", pricePerNight: 9000, status: "available" },
        { id: 302, number: "302", category: "executive", name: "Executive Room", pricePerNight: 9000, status: "occupied" },
        { id: 401, number: "401", category: "family", name: "Family Room", pricePerNight: 11000, status: "cleaning" },
        { id: 402, number: "402", category: "family", name: "Family Room", pricePerNight: 11000, status: "reserved" }
      ],
      customers: [
        { id: 501, name: "Miriam Njeri", phone: "+254 712 345 601", email: "miriam.njeri@example.test" },
        { id: 502, name: "Daniel Otieno", phone: "+254 723 456 702", email: "daniel.otieno@example.test" },
        { id: 503, name: "Amina Hassan", phone: "+254 734 567 803", email: "amina.hassan@example.test" },
        { id: 504, name: "Peter Mwangi", phone: "+254 745 678 904", email: "peter.mwangi@example.test" },
        { id: 505, name: "Grace Wambui", phone: "+254 756 789 105", email: "grace.wambui@example.test" }
      ],
      bookings: [
        { id: 6101, customerId: 501, roomId: 101, checkIn: today, checkOut: dateOffset(2), totalAmount: 9000, status: "confirmed", createdAt: isoNow(), checkedInAt: "", checkedOutAt: "" },
        { id: 6102, customerId: 502, roomId: 302, checkIn: dateOffset(-2), checkOut: today, totalAmount: 18000, status: "checked_in", createdAt: new Date(Date.now() - 3 * 86400000).toISOString(), checkedInAt: new Date(Date.now() - 2 * 86400000).toISOString(), checkedOutAt: "" },
        { id: 6103, customerId: 503, roomId: 201, checkIn: dateOffset(1), checkOut: dateOffset(3), totalAmount: 13000, status: "confirmed", createdAt: new Date(Date.now() - 86400000).toISOString(), checkedInAt: "", checkedOutAt: "" },
        { id: 6104, customerId: 504, roomId: 102, checkIn: dateOffset(3), checkOut: dateOffset(5), totalAmount: 9000, status: "confirmed", createdAt: isoNow(), checkedInAt: "", checkedOutAt: "" },
        { id: 6105, customerId: 501, roomId: 301, checkIn: dateOffset(-6), checkOut: dateOffset(-4), totalAmount: 18000, status: "checked_out", createdAt: new Date(Date.now() - 7 * 86400000).toISOString(), checkedInAt: new Date(Date.now() - 6 * 86400000).toISOString(), checkedOutAt: new Date(Date.now() - 4 * 86400000).toISOString() },
        { id: 6106, customerId: 505, roomId: 402, checkIn: dateOffset(6), checkOut: dateOffset(8), totalAmount: 22000, status: "pending", createdAt: isoNow(), checkedInAt: "", checkedOutAt: "" }
      ],
      payments: [
        { id: "RCPT-DEMO-001", bookingId: 6101, amount: 3000, method: "mpesa", reference: "QX71DEMO", date: today, recordedBy: "Faith Njeri", createdAt: isoNow() },
        { id: "RCPT-DEMO-002", bookingId: 6102, amount: 15000, method: "card", reference: "CARD-DEMO-221", date: dateOffset(-2), recordedBy: "Faith Njeri", createdAt: new Date(Date.now() - 2 * 86400000).toISOString() },
        { id: "RCPT-DEMO-003", bookingId: 6103, amount: 13000, method: "mpesa", reference: "QX82DEMO", date: today, recordedBy: "Faith Njeri", createdAt: isoNow() },
        { id: "RCPT-DEMO-004", bookingId: 6105, amount: 18000, method: "cash", reference: "CASH-DEMO-104", date: dateOffset(-4), recordedBy: "Faith Njeri", createdAt: new Date(Date.now() - 4 * 86400000).toISOString() }
      ],
      guestRequests: [],
      housekeepingTasks: [],
      maintenanceRequests: [],
      shiftHandovers: [],
      foodOrders: [
        { id: 9301, customerId: 501, bookingId: 6101, items: [{ name: "Chicken Curry and Rice", quantity: 1 }, { name: "Avocado and Tomato Salad", quantity: 1 }], total: 1450, paymentStatus: "paid", status: "preparing", createdAt: isoNow() },
        { id: 9302, customerId: 502, bookingId: 6102, items: [{ name: "Eggs on Toast", quantity: 2 }], total: 1800, paymentStatus: "paid", status: "ready", createdAt: isoNow() },
        { id: 9303, customerId: 503, bookingId: 6103, items: [{ name: "Chicken Curry and Rice", quantity: 1 }], total: 1250, paymentStatus: "pending", status: "confirmed", createdAt: new Date(Date.now() - 86400000).toISOString() }
      ],
      notifications: [
        { id: "N-DEMO-1", title: "Arrival expected today", message: "Booking #6101 is expected to arrive today. Check the room assignment and balance.", type: "arrival", bookingId: 6101, createdAt: isoNow(), read: false },
        { id: "N-DEMO-2", title: "Departure due today", message: "Booking #6102 is scheduled to check out today and has an outstanding balance.", type: "departure", bookingId: 6102, createdAt: isoNow(), read: false },
        { id: "N-DEMO-3", title: "Room needs attention", message: "Room 401 is marked Cleaning and should be made available after housekeeping.", type: "room", roomId: 401, createdAt: isoNow(), read: false }
      ],
      messages: makeSeedMessages()
    };
  }

  function validState(value) {
    return value &&
      value.version === 1 &&
      value.receptionist &&
      Array.isArray(value.rooms) &&
      Array.isArray(value.customers) &&
      Array.isArray(value.bookings) &&
      Array.isArray(value.payments) &&
      Array.isArray(value.foodOrders) &&
      Array.isArray(value.notifications);
  }

  function persistState(showError) {
    if (!storageAvailable) {
      return false;
    }

    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
      return true;
    } catch (error) {
      storageAvailable = false;
      console.error("Could not save receptionist demo data:", error);
      if (showError !== false) {
        showStorageNotice("Changes are visible for this visit but could not be saved in this browser.");
      }
      return false;
    }
  }

  function loadState() {
    try {
      const saved = window.localStorage.getItem(STORAGE_KEY);
      if (!saved) {
        state = makeSeedState();
        persistState();
        return;
      }

      const parsed = JSON.parse(saved);
      if (!validState(parsed)) {
        throw new Error("Saved receptionist demo data has an unsupported format.");
      }
      if (!Array.isArray(parsed.messages)) {
        parsed.messages = makeSeedMessages();
      }
      state = parsed;
    } catch (error) {
      state = makeSeedState();
      storageAvailable = false;
      console.error("Could not load receptionist demo data:", error);
      showStorageNotice("Saved demo data could not be read. The page is showing temporary sample data and will not overwrite the saved copy.");
    }
  }

  function ensureSharedCollections() {
    ["guestRequests", "housekeepingTasks", "maintenanceRequests", "shiftHandovers"].forEach(function (key) {
      if (!Array.isArray(state[key])) {
        state[key] = [];
      }
    });
    if (!Array.isArray(state.messages)) {
      state.messages = makeSeedMessages();
    }
  }

  function showStorageNotice(message) {
    if (!elements.storageNotice) {
      return;
    }
    elements.storageNotice.textContent = message;
    elements.storageNotice.hidden = false;
  }

  function escapeHtml(value) {
    return String(value == null ? "" : value).replace(/[&<>"']/g, function (character) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
      }[character];
    });
  }

  function money(amount) {
    return "KSh " + Number(amount || 0).toLocaleString("en-KE", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function readableDate(dateValue) {
    if (!dateValue) {
      return "Not recorded";
    }
    const date = new Date(dateValue.length === 10 ? dateValue + "T00:00:00" : dateValue);
    if (Number.isNaN(date.getTime())) {
      return "Not recorded";
    }
    return new Intl.DateTimeFormat("en-KE", {
      day: "numeric",
      month: "short",
      year: "numeric"
    }).format(date);
  }

  function readableDateTime(dateValue) {
    if (!dateValue) {
      return "Not recorded";
    }
    const date = new Date(dateValue);
    if (Number.isNaN(date.getTime())) {
      return "Not recorded";
    }
    return new Intl.DateTimeFormat("en-KE", {
      day: "numeric",
      month: "short",
      hour: "2-digit",
      minute: "2-digit"
    }).format(date);
  }

  function label(value) {
    return String(value || "")
      .replace(/_/g, " ")
      .replace(/\b\w/g, function (character) {
        return character.toUpperCase();
      });
  }

  function badge(value) {
    const safeValue = String(value || "unknown").toLowerCase().replace(/[^a-z0-9-]+/g, "-");
    return '<span class="status-badge status-' + safeValue + '">' + escapeHtml(label(value)) + "</span>";
  }

  function getCustomer(customerId) {
    return state.customers.find(function (customer) {
      return Number(customer.id) === Number(customerId);
    }) || null;
  }

  function getRoom(roomId) {
    return state.rooms.find(function (room) {
      return Number(room.id) === Number(roomId);
    }) || null;
  }

  function getBooking(bookingId) {
    return state.bookings.find(function (booking) {
      return Number(booking.id) === Number(bookingId);
    }) || null;
  }

  function getBookingFoodTotal(bookingId) {
    return state.foodOrders
      .filter(function (order) {
        return Number(order.bookingId) === Number(bookingId);
      })
      .reduce(function (total, order) {
        return total + Number(order.total || 0);
      }, 0);
  }

  function getTotalCharges(booking) {
    return Number(booking.totalAmount || 0) + getBookingFoodTotal(booking.id);
  }

  function getPaidAmount(bookingId) {
    return state.payments
      .filter(function (payment) {
        return Number(payment.bookingId) === Number(bookingId);
      })
      .reduce(function (total, payment) {
        return total + Number(payment.amount || 0);
      }, 0);
  }

  function getBalance(booking) {
    return Math.max(0, getTotalCharges(booking) - getPaidAmount(booking.id));
  }

  function getPaymentStatus(booking) {
    const total = getTotalCharges(booking);
    const paid = getPaidAmount(booking.id);
    if (paid >= total && total > 0) {
      return "paid";
    }
    return paid > 0 ? "partial" : "unpaid";
  }

  function customerName(customerId) {
    const customer = getCustomer(customerId);
    return customer ? customer.name : "Unknown customer";
  }

  function roomLabel(roomId) {
    const room = getRoom(roomId);
    return room ? room.number + " · " + label(room.category) : "Unassigned";
  }

  function activeBooking(booking) {
    return ["pending", "confirmed", "checked_in"].includes(booking.status);
  }

  function bookingOverlaps(roomId, checkIn, checkOut, exceptBookingId) {
    return state.bookings.some(function (booking) {
      if (
        Number(booking.roomId) !== Number(roomId) ||
        Number(booking.id) === Number(exceptBookingId) ||
        !activeBooking(booking)
      ) {
        return false;
      }
      return checkIn < booking.checkOut && checkOut > booking.checkIn;
    });
  }

  function roomAvailableForStay(roomId, checkIn, checkOut, exceptBookingId) {
    const room = getRoom(roomId);
    if (!room || ["maintenance", "cleaning", "inspection"].includes(room.status)) {
      return false;
    }
    return !bookingOverlaps(roomId, checkIn, checkOut, exceptBookingId);
  }

  function syncRoomStatuses() {
    state.rooms.forEach(function (room) {
      if (room.status === "maintenance") {
        return;
      }

      const checkedInBooking = state.bookings.find(function (booking) {
        return Number(booking.roomId) === Number(room.id) && booking.status === "checked_in";
      });
      if (checkedInBooking) {
        room.status = "occupied";
        return;
      }

      const activeHousekeepingTask = state.housekeepingTasks.some(function (task) {
        return Number(task.roomId) === Number(room.id) && ["pending", "in_progress"].includes(task.status);
      });
      if (activeHousekeepingTask) {
        room.status = "cleaning";
        return;
      }

      if (["cleaning", "inspection"].includes(room.status)) {
        return;
      }

      const reservedBooking = state.bookings.find(function (booking) {
        return Number(booking.roomId) === Number(room.id) && ["pending", "confirmed"].includes(booking.status);
      });
      room.status = reservedBooking ? "reserved" : "available";
    });
  }

  function addNotification(title, message, type, bookingId, roomId) {
    state.notifications.unshift({
      id: "N-" + Date.now().toString(36).toUpperCase(),
      title: title,
      message: message,
      type: type,
      bookingId: bookingId || null,
      roomId: roomId || null,
      createdAt: isoNow(),
      read: false
    });
  }

  function toast(message, isError) {
    const node = document.createElement("div");
    node.className = "toast" + (isError ? " error" : "");
    node.textContent = message;
    elements.toastRegion.appendChild(node);
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () {
      node.remove();
    }, 4200);
  }

  function saveAndRender(message) {
    syncRoomStatuses();
    persistState();
    renderAll();
    if (message) {
      toast(message, false);
    }
  }

  function navigateToView(viewName, parameters) {
    if (!pageFiles[viewName]) {
      viewName = "dashboard";
    }

    const query = new URLSearchParams(parameters || {});
    const suffix = query.toString() ? "?" + query.toString() : "";
    window.location.href = pageFiles[viewName] + suffix;
  }

  function setActivePage() {
    const viewName = panelNames[document.body.dataset.page] ? document.body.dataset.page : "dashboard";
    document.querySelectorAll(".side-nav [data-view]").forEach(function (link) {
      const active = link.dataset.view === viewName;
      link.classList.toggle("active", active);
      if (active) {
        link.setAttribute("aria-current", "page");
      } else {
        link.removeAttribute("aria-current");
      }
    });

    const title = document.getElementById("topbarTitle");
    if (title) {
      title.textContent = panelNames[viewName];
    }
  }

  function installAdditionalSidebarLinks() {
    const nav = document.querySelector(".side-nav");
    if (!nav) {
      return;
    }
    const items = [
      ["reservations-calendar", "Reservations Calendar", "reservations-calendar.html", "fa-calendar-days"],
      ["guest-requests", "Guest Requests", "guest-requests.html", "fa-bell-concierge"],
      ["housekeeping", "Housekeeping", "housekeeping.html", "fa-broom"],
      ["invoices-receipts", "Invoices & Receipts", "invoices-receipts.html", "fa-receipt"],
      ["maintenance-requests", "Maintenance Requests", "maintenance-requests.html", "fa-screwdriver-wrench"],
      ["shift-handover", "Shift Handover", "shift-handover.html", "fa-clipboard-list"]
    ];
    const before = nav.querySelector('[data-view="reports"]');
    items.forEach(function (item) {
      if (nav.querySelector('[data-view="' + item[0] + '"]')) {
        return;
      }
      const link = document.createElement("a");
      link.className = "nav-link";
      link.href = item[2];
      link.dataset.view = item[0];
      link.innerHTML = '<i class="fa-solid ' + item[3] + '" aria-hidden="true"></i><span>' + item[1] + "</span>";
      nav.insertBefore(link, before || null);
    });

    installGroupedSidebarNavigation(nav);

    const logoutLink = document.getElementById("exitDemo");
    if (logoutLink) {
      const logoutLabel = logoutLink.querySelector("span");
      if (logoutLabel) {
        logoutLabel.textContent = "Logout";
      }
      logoutLink.classList.remove("nav-link");
      logoutLink.classList.add("topbar-logout");
      logoutLink.setAttribute("aria-label", "Logout");
      logoutLink.title = "Logout";
      const logoutIcon = logoutLink.querySelector("i");
      if (logoutIcon) {
        logoutIcon.setAttribute("aria-hidden", "true");
      }

      const demoStatus = document.querySelector(".topbar .demo-status");
      const topbar = document.querySelector(".topbar");
      if (demoStatus) {
        demoStatus.replaceWith(logoutLink);
      } else if (topbar) {
        topbar.appendChild(logoutLink);
      }
    }
  }

  function setSidebarGroupExpanded(groupElement, expanded) {
    const toggle = groupElement.querySelector(".sidebar-group-toggle");
    const content = groupElement.querySelector(".sidebar-group-content");
    groupElement.classList.toggle("is-open", expanded);
    toggle.setAttribute("aria-expanded", String(expanded));
    content.setAttribute("aria-hidden", String(!expanded));
    content.toggleAttribute("inert", !expanded);
  }

  function installGroupedSidebarNavigation(nav) {
    const groups = [
      {
        id: "reservations-rooms",
        title: "Reservations & Rooms",
        icon: "fa-calendar-days",
        views: ["bookings", "reservations-calendar", "checkins", "checkouts", "rooms"]
      },
      {
        id: "guest-services",
        title: "Guest Services",
        icon: "fa-bell-concierge",
        views: ["customers", "guest-requests", "food-orders"]
      },
      {
        id: "payments-billing",
        title: "Payments & Billing",
        icon: "fa-wallet",
        views: ["payments", "invoices-receipts"]
      },
      {
        id: "hotel-operations",
        title: "Hotel Operations",
        icon: "fa-screwdriver-wrench",
        views: ["housekeeping", "maintenance-requests", "shift-handover"]
      },
      {
        id: "reports-communication",
        title: "Reports & Communication",
        icon: "fa-comments",
        views: ["reports", "notifications", "staff-messages", "customer-messages"]
      }
    ];
    const linksByView = new Map();

    nav.querySelectorAll(":scope > [data-view]").forEach(function (link) {
      linksByView.set(link.dataset.view, link);
    });

    const dashboardLink = linksByView.get("dashboard");
    const profileLink = linksByView.get("profile");
    linksByView.delete("dashboard");
    linksByView.delete("profile");
    nav.replaceChildren();

    if (dashboardLink) {
      nav.appendChild(dashboardLink);
    }

    let activeGroup = null;
    groups.forEach(function (group) {
      const section = document.createElement("section");
      section.className = "sidebar-group";
      section.dataset.sidebarGroup = group.id;

      const toggle = document.createElement("button");
      toggle.className = "sidebar-group-toggle";
      toggle.type = "button";
      toggle.id = "sidebar-group-toggle-" + group.id;
      toggle.setAttribute("aria-expanded", "false");
      toggle.setAttribute("aria-controls", "sidebar-group-content-" + group.id);

      const title = document.createElement("span");
      title.className = "sidebar-group-title";
      const icon = document.createElement("i");
      icon.className = "fa-solid " + group.icon;
      icon.setAttribute("aria-hidden", "true");
      const titleText = document.createElement("span");
      titleText.textContent = group.title;
      title.append(icon, titleText);

      const chevron = document.createElement("i");
      chevron.className = "fa-solid fa-chevron-down sidebar-group-chevron";
      chevron.setAttribute("aria-hidden", "true");
      toggle.append(title, chevron);

      const content = document.createElement("div");
      content.className = "sidebar-group-content";
      content.id = "sidebar-group-content-" + group.id;
      content.setAttribute("role", "group");
      content.setAttribute("aria-labelledby", toggle.id);
      content.setAttribute("aria-hidden", "true");
      content.setAttribute("inert", "");

      const items = document.createElement("div");
      items.className = "sidebar-group-items";
      group.views.forEach(function (view) {
        const link = linksByView.get(view);
        if (link) {
          items.appendChild(link);
          linksByView.delete(view);
        }
      });

      content.appendChild(items);
      section.append(toggle, content);
      nav.appendChild(section);

      toggle.addEventListener("click", function () {
        const shouldExpand = !section.classList.contains("is-open");
        nav.querySelectorAll(".sidebar-group").forEach(function (otherGroup) {
          setSidebarGroupExpanded(otherGroup, false);
        });
        if (shouldExpand) {
          setSidebarGroupExpanded(section, true);
        }
      });

      if (group.views.includes(document.body.dataset.page)) {
        activeGroup = section;
      }
    });

    linksByView.forEach(function (link) {
      nav.appendChild(link);
    });
    if (profileLink) {
      nav.appendChild(profileLink);
    }

    if (activeGroup) {
      setSidebarGroupExpanded(activeGroup, true);
    }
  }

  function closeSidebar() {
    if (!elements.sidebar || !elements.sidebarScrim || !elements.mobileMenuButton) {
      return;
    }
    elements.sidebar.classList.remove("open");
    elements.sidebarScrim.hidden = true;
    elements.mobileMenuButton.setAttribute("aria-expanded", "false");
    elements.mobileMenuButton.setAttribute("aria-label", "Open navigation");
  }

  function initials(name) {
    return String(name || "Front Desk")
      .trim()
      .split(/\s+/)
      .slice(0, 2)
      .map(function (part) {
        return part.charAt(0).toUpperCase();
      })
      .join("");
  }

  function setReceptionistName() {
    const name = state.receptionist.name || "Receptionist";
    const textValues = {
      sidebarReceptionistName: name,
      topbarReceptionistName: name,
      welcomeName: name.split(/\s+/)[0],
      topbarInitials: initials(name),
      profileInitials: initials(name),
      profileName: name
    };
    Object.keys(textValues).forEach(function (id) {
      const element = document.getElementById(id);
      if (element) {
        element.textContent = textValues[id];
      }
    });
    const nameInput = document.getElementById("profileNameInput");
    const emailInput = document.getElementById("profileEmailInput");
    if (nameInput) {
      nameInput.value = name;
    }
    if (emailInput) {
      emailInput.value = state.receptionist.email || "";
    }
  }

  function renderDashboards() {
    const active = state.bookings.filter(activeBooking);
    const arrivals = active.filter(function (booking) {
      return booking.checkIn === today && ["pending", "confirmed"].includes(booking.status);
    });
    const departures = active.filter(function (booking) {
      return booking.checkOut === today && booking.status === "checked_in";
    });
    const availableRooms = state.rooms.filter(function (room) {
      return room.status === "available";
    }).length;
    const occupiedRooms = state.rooms.filter(function (room) {
      return room.status === "occupied";
    }).length;
    const pendingBalances = active.reduce(function (total, booking) {
      return total + getBalance(booking);
    }, 0);

    document.getElementById("metricBookings").textContent = state.bookings.length;
    document.getElementById("metricCheckins").textContent = arrivals.length;
    document.getElementById("metricCheckouts").textContent = departures.length;
    document.getElementById("metricAvailable").textContent = availableRooms;
    document.getElementById("metricOccupied").textContent = occupiedRooms;
    document.getElementById("metricBalance").textContent = money(pendingBalances);
    document.getElementById("todayLabel").textContent = readableDate(today);

    document.getElementById("dashboardArrivals").innerHTML = arrivals.length
      ? arrivals.slice(0, 4).map(function (booking) {
        const customer = getCustomer(booking.customerId);
        return '<tr><td><span class="primary-cell">#' + booking.id + '</span></td><td>' + escapeHtml(customerName(booking.customerId)) + '</td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + badge(getPaymentStatus(booking)) + '</td><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">Open</button></td></tr>';
      }).join("")
      : emptyRow(5, "No expected arrivals today.");

    document.getElementById("dashboardDepartures").innerHTML = departures.length
      ? departures.slice(0, 4).map(function (booking) {
        return '<tr><td><span class="primary-cell">#' + booking.id + '</span></td><td>' + escapeHtml(customerName(booking.customerId)) + '</td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + money(getBalance(booking)) + '</td><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">Open</button></td></tr>';
      }).join("")
      : emptyRow(5, "No expected departures today.");

    const recentBookings = state.bookings.slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    }).slice(0, 5);
    document.getElementById("dashboardBookings").innerHTML = recentBookings.length
      ? recentBookings.map(function (booking) {
        return '<tr><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">#' + booking.id + '</button></td><td>' + escapeHtml(customerName(booking.customerId)) + '</td><td>' + escapeHtml(readableDate(booking.checkIn)) + ' - ' + escapeHtml(readableDate(booking.checkOut)) + '</td><td>' + badge(booking.status) + '</td></tr>';
      }).join("")
      : emptyRow(4, "No bookings have been added.");

    const recentPayments = state.payments.slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    }).slice(0, 5);
    document.getElementById("dashboardPayments").innerHTML = recentPayments.length
      ? recentPayments.map(function (payment) {
        return '<tr><td>' + escapeHtml(customerName((getBooking(payment.bookingId) || {}).customerId)) + '</td><td>' + money(payment.amount) + '</td><td>' + escapeHtml(label(payment.method)) + '</td><td>' + escapeHtml(readableDate(payment.date)) + '</td></tr>';
      }).join("")
      : emptyRow(4, "No payments have been recorded.");
  }

  function emptyRow(columns, message) {
    return '<tr><td class="empty-row" colspan="' + columns + '">' + escapeHtml(message) + "</td></tr>";
  }

  function renderBookings() {
    const search = document.getElementById("bookingSearch").value.trim().toLowerCase();
    const status = document.getElementById("bookingStatusFilter").value;
    const checkInDate = document.getElementById("bookingDateFilter").value;
    const filtered = state.bookings.filter(function (booking) {
      const customer = getCustomer(booking.customerId) || {};
      const searchable = [booking.id, customer.name, customer.phone, customer.email].join(" ").toLowerCase();
      return (!search || searchable.includes(search)) &&
        (status === "all" || booking.status === status) &&
        (!checkInDate || booking.checkIn === checkInDate);
    }).sort(function (a, b) {
      return b.checkIn.localeCompare(a.checkIn) || b.id - a.id;
    });

    document.getElementById("bookingsTable").innerHTML = filtered.length
      ? filtered.map(function (booking) {
        const customer = getCustomer(booking.customerId) || {};
        const actions = [
          '<button class="icon-button" type="button" title="View details" aria-label="View booking #' + booking.id + '" data-action="booking-view" data-id="' + booking.id + '"><i class="fa-solid fa-eye"></i></button>'
        ];
        if (booking.status === "pending") {
          actions.push('<button class="icon-button" type="button" title="Confirm booking" aria-label="Confirm booking #' + booking.id + '" data-action="booking-confirm" data-id="' + booking.id + '"><i class="fa-solid fa-check"></i></button>');
        }
        if (["pending", "confirmed"].includes(booking.status)) {
          actions.push('<button class="icon-button danger-icon" type="button" title="Cancel booking" aria-label="Cancel booking #' + booking.id + '" data-action="booking-cancel" data-id="' + booking.id + '"><i class="fa-solid fa-xmark"></i></button>');
        }
        return '<tr><td><span class="primary-cell">#' + booking.id + '</span><span class="secondary-cell">' + escapeHtml(readableDate(booking.createdAt)) + '</span></td><td><span class="primary-cell">' + escapeHtml(customer.name || "Unknown customer") + '</span><span class="secondary-cell">' + escapeHtml(customer.phone || "No phone recorded") + '</span></td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + escapeHtml(readableDate(booking.checkIn)) + '<span class="secondary-cell">to ' + escapeHtml(readableDate(booking.checkOut)) + '</span></td><td>' + money(getTotalCharges(booking)) + '</td><td>' + money(getBalance(booking)) + '</td><td>' + badge(booking.status) + '<span class="secondary-cell">' + escapeHtml(label(getPaymentStatus(booking))) + ' payment</span></td><td><div class="table-actions">' + actions.join("") + '</div></td></tr>';
      }).join("")
      : emptyRow(8, "No bookings match these filters.");
  }

  function renderCheckins() {
    document.getElementById("checkinDateChip").innerHTML = '<i class="fa-regular fa-calendar"></i>' + escapeHtml(readableDate(today));
    const search = document.getElementById("checkinSearch").value.trim().toLowerCase();
    const arrivals = state.bookings.filter(function (booking) {
      const customer = getCustomer(booking.customerId) || {};
      const matchesSearch = [booking.id, customer.name, customer.phone].join(" ").toLowerCase().includes(search);
      return ["pending", "confirmed"].includes(booking.status) && booking.checkIn <= today && matchesSearch;
    }).sort(function (a, b) {
      return a.checkIn.localeCompare(b.checkIn);
    });

    document.getElementById("checkinsTable").innerHTML = arrivals.length
      ? arrivals.map(function (booking) {
        const customer = getCustomer(booking.customerId) || {};
        const dueLabel = booking.checkIn < today ? '<span class="secondary-cell overdue-text">Overdue arrival</span>' : '<span class="secondary-cell">Expected today</span>';
        return '<tr><td><span class="primary-cell">#' + booking.id + '</span>' + dueLabel + '</td><td><span class="primary-cell">' + escapeHtml(customer.name || "Unknown customer") + '</span><span class="secondary-cell">' + escapeHtml(customer.phone || "No phone recorded") + '</span></td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + badge(getPaymentStatus(booking)) + '</td><td>' + money(getBalance(booking)) + '</td><td><button class="button-primary small-button" type="button" data-action="booking-checkin" data-id="' + booking.id + '"><i class="fa-solid fa-right-to-bracket"></i>Check in</button></td></tr>';
      }).join("")
      : emptyRow(6, "No expected or overdue arrivals match your search.");
  }

  function renderCheckouts() {
    document.getElementById("checkoutDateChip").innerHTML = '<i class="fa-regular fa-calendar"></i>' + escapeHtml(readableDate(today));
    const search = document.getElementById("checkoutSearch").value.trim().toLowerCase();
    const departures = state.bookings.filter(function (booking) {
      const customer = getCustomer(booking.customerId) || {};
      const searchable = [booking.id, customer.name, customer.phone].join(" ").toLowerCase();
      return booking.status === "checked_in" &&
        booking.checkOut <= today &&
        searchable.includes(search);
    }).sort(function (a, b) {
      return a.checkOut.localeCompare(b.checkOut);
    });

    document.getElementById("checkoutsTable").innerHTML = departures.length
      ? departures.map(function (booking) {
        const customer = getCustomer(booking.customerId) || {};
        const late = booking.checkOut < today;
        return '<tr><td><span class="primary-cell">#' + booking.id + '</span>' + (late ? '<span class="secondary-cell overdue-text">Overdue</span>' : "") + '</td><td>' + escapeHtml(customer.name || "Unknown customer") + '</td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + escapeHtml(readableDate(booking.checkOut)) + '</td><td>' + money(getTotalCharges(booking)) + '</td><td>' + money(getBalance(booking)) + '</td><td><button class="button-primary small-button" type="button" data-action="booking-checkout" data-id="' + booking.id + '"><i class="fa-solid fa-key"></i>Check out</button></td></tr>';
      }).join("")
      : emptyRow(7, "No current guests are due to check out.");
  }

  function renderRooms() {
    const grid = document.getElementById("roomsGrid");
    grid.innerHTML = state.rooms.slice().sort(function (a, b) {
      return a.number.localeCompare(b.number, undefined, { numeric: true });
    }).map(function (room) {
      const occupantBooking = state.bookings.find(function (booking) {
        return Number(booking.roomId) === Number(room.id) && booking.status === "checked_in";
      });
      const occupant = occupantBooking ? customerName(occupantBooking.customerId) : "";
      return '<button class="room-card" type="button" data-action="room-view" data-id="' + room.id + '"><span class="room-card-top"><h3>Room ' + escapeHtml(room.number) + '</h3>' + badge(room.status) + '</span><p>' + escapeHtml(label(room.category)) + ' · ' + escapeHtml(room.name) + '</p><span class="room-rate">' + money(room.pricePerNight) + ' / night</span>' + (occupant ? '<span class="secondary-cell">Guest: ' + escapeHtml(occupant) + '</span>' : "") + '</button>';
    }).join("");
  }

  function renderCustomers() {
    const search = document.getElementById("customerSearch").value.trim().toLowerCase();
    const filtered = state.customers.filter(function (customer) {
      return [customer.id, customer.name, customer.email, customer.phone].join(" ").toLowerCase().includes(search);
    }).sort(function (a, b) {
      return a.name.localeCompare(b.name);
    });

    document.getElementById("customersTable").innerHTML = filtered.length
      ? filtered.map(function (customer) {
        const bookings = state.bookings.filter(function (booking) {
          return Number(booking.customerId) === Number(customer.id);
        });
        const currentStay = bookings.find(function (booking) {
          return booking.status === "checked_in";
        });
        return '<tr><td><span class="primary-cell">' + escapeHtml(customer.name) + '</span><span class="secondary-cell">Customer #' + customer.id + '</span></td><td>' + escapeHtml(customer.phone) + '</td><td>' + escapeHtml(customer.email || "Not provided") + '</td><td>' + bookings.length + '</td><td>' + (currentStay ? escapeHtml(roomLabel(currentStay.roomId)) : "—") + '</td><td><button class="button-secondary small-button" type="button" data-action="customer-view" data-id="' + customer.id + '">View profile</button></td></tr>';
      }).join("")
      : emptyRow(6, "No customers match your search.");
  }

  function renderPaymentOptions() {
    const select = document.getElementById("paymentBooking");
    const previousValue = select.value;
    const eligible = state.bookings.filter(function (booking) {
      return activeBooking(booking) && getBalance(booking) > 0;
    }).sort(function (a, b) {
      return b.id - a.id;
    });
    select.innerHTML = '<option value="">Select a booking</option>' + eligible.map(function (booking) {
      return '<option value="' + booking.id + '">#' + booking.id + " · " + escapeHtml(customerName(booking.customerId)) + " · " + money(getBalance(booking)) + " due</option>";
    }).join("");
    if (eligible.some(function (booking) {
      return String(booking.id) === previousValue;
    })) {
      select.value = previousValue;
    }
    updatePaymentBalance();
  }

  function renderPayments() {
    const search = document.getElementById("paymentSearch").value.trim().toLowerCase();
    const payments = state.payments.filter(function (payment) {
      const booking = getBooking(payment.bookingId) || {};
      const customer = getCustomer(booking.customerId) || {};
      return [payment.id, payment.reference, payment.bookingId, customer.name, customer.phone].join(" ").toLowerCase().includes(search);
    }).sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });

    document.getElementById("paymentsTable").innerHTML = payments.length
      ? payments.map(function (payment) {
        const booking = getBooking(payment.bookingId) || {};
        return '<tr><td><span class="primary-cell">' + escapeHtml(payment.id) + '</span></td><td>#' + escapeHtml(payment.bookingId) + '</td><td>' + escapeHtml(customerName(booking.customerId)) + '</td><td>' + money(payment.amount) + '</td><td>' + escapeHtml(label(payment.method)) + '</td><td>' + escapeHtml(payment.reference) + '</td><td>' + escapeHtml(readableDate(payment.date)) + '</td><td>' + escapeHtml(payment.recordedBy) + '</td><td><button class="icon-button" type="button" title="Print receipt" aria-label="Print receipt ' + escapeHtml(payment.id) + '" data-action="payment-receipt" data-id="' + escapeHtml(payment.id) + '"><i class="fa-solid fa-print"></i></button></td></tr>';
      }).join("")
      : emptyRow(9, "No payments match your search.");
  }

  function renderFoodOrders() {
    const search = document.getElementById("foodOrderSearch").value.trim().toLowerCase();
    const status = document.getElementById("foodOrderStatusFilter").value;
    const orders = state.foodOrders.filter(function (order) {
      const customer = getCustomer(order.customerId) || {};
      const booking = getBooking(order.bookingId);
      const room = booking ? getRoom(booking.roomId) : null;
      const itemNames = order.items.map(function (item) {
        return item.name;
      }).join(" ");
      const searchable = [order.id, customer.name, room ? room.number : "", itemNames].join(" ").toLowerCase();
      return (!search || searchable.includes(search)) && (status === "all" || order.status === status);
    }).sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });

    document.getElementById("foodOrdersTable").innerHTML = orders.length
      ? orders.map(function (order) {
        const booking = getBooking(order.bookingId);
        const room = booking ? getRoom(booking.roomId) : null;
        const items = order.items.map(function (item) {
          return escapeHtml(item.quantity + " × " + item.name);
        }).join(", ");
        return '<tr><td><span class="primary-cell">#' + order.id + '</span></td><td>' + escapeHtml(customerName(order.customerId)) + '<span class="secondary-cell">' + (room ? "Room " + escapeHtml(room.number) : "No room linked") + '</span></td><td>' + items + '</td><td>' + money(order.total) + '</td><td>' + badge(order.paymentStatus) + '</td><td>' + badge(order.status) + '</td><td>' + escapeHtml(readableDateTime(order.createdAt)) + '</td></tr>';
      }).join("")
      : emptyRow(7, "No food orders match this filter.");
  }

  function renderReports() {
    const date = document.getElementById("reportDate").value || today;
    const createdBookings = state.bookings.filter(function (booking) {
      return String(booking.createdAt).slice(0, 10) === date;
    });
    const checkins = state.bookings.filter(function (booking) {
      return booking.checkedInAt && String(booking.checkedInAt).slice(0, 10) === date;
    });
    const checkouts = state.bookings.filter(function (booking) {
      return booking.checkedOutAt && String(booking.checkedOutAt).slice(0, 10) === date;
    });
    const dailyPayments = state.payments.filter(function (payment) {
      return payment.date === date;
    });
    const amountReceived = dailyPayments.reduce(function (total, payment) {
      return total + Number(payment.amount || 0);
    }, 0);
    const outstanding = state.bookings.filter(activeBooking).reduce(function (total, booking) {
      return total + getBalance(booking);
    }, 0);
    const cancelled = state.bookings.filter(function (booking) {
      return booking.status === "cancelled";
    }).length;

    document.getElementById("reportBookings").textContent = createdBookings.length;
    document.getElementById("reportCheckins").textContent = checkins.length;
    document.getElementById("reportCheckouts").textContent = checkouts.length;
    document.getElementById("reportPayments").textContent = money(amountReceived);
    document.getElementById("reportBalances").textContent = money(outstanding);
    document.getElementById("reportCancelled").textContent = cancelled;

    const methods = ["mpesa", "cash", "bank_transfer", "card"];
    const totals = methods.map(function (method) {
      return {
        method: method,
        amount: dailyPayments.filter(function (payment) {
          return payment.method === method;
        }).reduce(function (total, payment) {
          return total + Number(payment.amount || 0);
        }, 0)
      };
    });
    const max = Math.max.apply(null, totals.map(function (item) {
      return item.amount;
    }).concat([1]));
    document.getElementById("paymentChart").innerHTML = totals.map(function (item) {
      return '<div class="bar-row"><span>' + escapeHtml(label(item.method)) + '</span><div class="bar-track"><div class="bar-fill" style="width:' + Math.round((item.amount / max) * 100) + '%"></div></div><strong>' + money(item.amount) + '</strong></div>';
    }).join("");
  }

  function renderNotifications() {
    renderNotificationCounts();
    const list = state.notifications.slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });

    document.getElementById("notificationList").innerHTML = list.length
      ? list.map(function (item) {
        const icon = item.type === "payment" ? "fa-wallet" : item.type === "room" ? "fa-bed" : item.type === "departure" ? "fa-right-from-bracket" : "fa-bell";
        return '<article class="notification-card' + (item.read ? "" : " unread") + '"><i class="fa-solid ' + icon + '" aria-hidden="true"></i><div class="notification-card-content"><strong>' + escapeHtml(item.title) + '</strong><p>' + escapeHtml(item.message) + '</p><small>' + escapeHtml(readableDateTime(item.createdAt)) + '</small></div>' + (item.bookingId ? '<button class="button-secondary small-button" type="button" data-action="notification-open" data-id="' + escapeHtml(item.id) + '">Open booking</button>' : '<button class="icon-button" type="button" title="Mark as read" aria-label="Mark notification as read" data-action="notification-read" data-id="' + escapeHtml(item.id) + '"><i class="fa-solid fa-check"></i></button>') + '</article>';
      }).join("")
      : '<div class="panel empty-state">No notifications to display.</div>';
  }

  function dateFromInput(value) {
    return new Date(value + "T00:00:00");
  }

  function addDaysToDate(date, count) {
    const result = new Date(date.getTime());
    result.setDate(result.getDate() + count);
    return result;
  }

  function calendarBookingButton(booking, kind) {
    return '<button class="calendar-booking ' + kind + '" type="button" data-action="booking-view" data-id="' + booking.id + '">' +
      escapeHtml(kind === "arrival" ? "Arrive" : "Depart") + " · #" + booking.id + " · " +
      escapeHtml(customerName(booking.customerId)) + " · Room " +
      escapeHtml((getRoom(booking.roomId) || {}).number || "—") + "</button>";
  }

  function renderReservationsCalendar() {
    const periodInput = document.getElementById("calendarPeriod");
    const dateInput = document.getElementById("calendarDate");
    const monthView = document.getElementById("calendarMonthView");
    const agendaView = document.getElementById("calendarAgendaView");
    const heading = document.getElementById("calendarPeriodHeading");
    if (!periodInput || !dateInput || !monthView || !agendaView || !heading) return;

    const period = periodInput.value;
    const selectedDate = dateFromInput(dateInput.value || today);
    let start = new Date(selectedDate.getTime());
    let end;
    if (period === "day") {
      end = addDaysToDate(start, 1);
      heading.textContent = readableDate(toDateInputValue(start));
    } else if (period === "week") {
      start = addDaysToDate(start, -((start.getDay() + 6) % 7));
      end = addDaysToDate(start, 7);
      heading.textContent = readableDate(toDateInputValue(start)) + " – " + readableDate(toDateInputValue(addDaysToDate(end, -1)));
    } else {
      start = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
      end = new Date(selectedDate.getFullYear(), selectedDate.getMonth() + 1, 1);
      heading.textContent = start.toLocaleDateString(undefined, { month: "long", year: "numeric" });
    }

    const startKey = toDateInputValue(start);
    const endKey = toDateInputValue(end);
    const visible = state.bookings.filter(function (booking) {
      return booking.status !== "cancelled" && booking.checkIn < endKey && booking.checkOut > startKey;
    }).sort(function (a, b) { return a.checkIn.localeCompare(b.checkIn) || a.id - b.id; });

    monthView.hidden = period !== "month";
    agendaView.hidden = period === "month";
    if (period === "month") {
      const days = new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();
      const cells = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"].map(function (day) {
        return '<div class="calendar-weekday">' + day + "</div>";
      });
      for (let blank = 0; blank < (start.getDay() + 6) % 7; blank++) {
        cells.push('<div class="calendar-day empty" aria-hidden="true"></div>');
      }
      for (let day = 1; day <= days; day++) {
        const key = toDateInputValue(new Date(start.getFullYear(), start.getMonth(), day));
        const arrivals = visible.filter(function (booking) { return booking.checkIn === key; });
        const departures = visible.filter(function (booking) { return booking.checkOut === key; });
        cells.push('<div class="calendar-day"><strong>' + day + "</strong>" +
          arrivals.map(function (booking) { return calendarBookingButton(booking, "arrival"); }).join("") +
          departures.map(function (booking) { return calendarBookingButton(booking, "departure"); }).join("") +
          "</div>");
      }
      monthView.innerHTML = cells.join("");
    } else {
      const table = document.getElementById("calendarAgendaTable");
      table.innerHTML = visible.length ? visible.map(function (booking) {
        return '<tr><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">#' + booking.id + "</button></td>" +
          "<td>" + escapeHtml(customerName(booking.customerId)) + "</td><td>" + escapeHtml(roomLabel(booking.roomId)) + "</td>" +
          "<td>" + (booking.checkIn >= startKey && booking.checkIn < endKey ? escapeHtml(readableDate(booking.checkIn)) : "—") + "</td>" +
          "<td>" + (booking.checkOut >= startKey && booking.checkOut < endKey ? escapeHtml(readableDate(booking.checkOut)) : "—") + "</td>" +
          "<td>" + badge(booking.status) + "</td></tr>";
      }).join("") : emptyRow(6, "No reservations in this period.");
    }

    const availability = document.getElementById("calendarRoomAvailability");
    if (availability) {
      availability.innerHTML = state.rooms.slice().sort(function (a, b) {
        return a.number.localeCompare(b.number, undefined, { numeric: true });
      }).map(function (room) {
        return '<span class="availability-item"><strong>Room ' + escapeHtml(room.number) + "</strong>" + badge(room.status) + "</span>";
      }).join("");
    }
    const upcomingTable = document.getElementById("calendarUpcomingTable");
    if (upcomingTable) {
      const upcoming = state.bookings.filter(function (booking) {
        return ["pending", "confirmed"].includes(booking.status) && booking.checkIn >= today;
      }).sort(function (a, b) { return a.checkIn.localeCompare(b.checkIn); }).slice(0, 8);
      upcomingTable.innerHTML = upcoming.length ? upcoming.map(function (booking) {
        return '<tr><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">#' + booking.id + "</button></td>" +
          "<td>" + escapeHtml(customerName(booking.customerId)) + "</td><td>" + escapeHtml(readableDate(booking.checkIn)) +
          "</td><td>" + escapeHtml(roomLabel(booking.roomId)) + "</td></tr>";
      }).join("") : emptyRow(4, "No upcoming reservations.");
    }
  }

  function renderGuestRequests() {
    const bookingSelect = document.getElementById("guestRequestBooking");
    if (bookingSelect) {
      const selected = bookingSelect.value;
      bookingSelect.innerHTML = '<option value="">Walk-in / not linked</option>' + state.bookings.map(function (booking) {
        return '<option value="' + booking.id + '">#' + booking.id + " · " + escapeHtml(customerName(booking.customerId)) + "</option>";
      }).join("");
      bookingSelect.value = selected;
    }
    const search = ((document.getElementById("guestRequestSearch") || {}).value || "").trim().toLowerCase();
    const status = (document.getElementById("guestRequestStatusFilter") || {}).value || "all";
    const filtered = state.guestRequests.filter(function (request) {
      const searchable = [request.id, request.guestName, request.requestType, request.details].join(" ").toLowerCase();
      return searchable.includes(search) && (status === "all" || request.status === status);
    }).sort(function (a, b) { return String(b.createdAt).localeCompare(String(a.createdAt)); });
    const table = document.getElementById("guestRequestsTable");
    if (table) {
      table.innerHTML = filtered.length ? filtered.map(function (request) {
        return "<tr><td>#" + escapeHtml(request.id) + "</td><td>" + escapeHtml(request.guestName) +
          (request.bookingId ? '<span class="secondary-cell">Booking #' + escapeHtml(request.bookingId) + "</span>" : "") +
          "</td><td>" + escapeHtml(label(request.requestType)) + "</td><td>" + escapeHtml(request.details) +
          '</td><td><span class="status-pill ' + escapeHtml(request.status) + '">' + escapeHtml(label(request.status)) + "</span></td><td>" +
          '<select class="row-status-select" data-request-status="' + escapeHtml(request.id) + '">' +
          ["pending", "processing", "completed"].map(function (option) {
            return '<option value="' + option + '"' + (request.status === option ? " selected" : "") + ">" + label(option) + "</option>";
          }).join("") + '</select> <button class="button-secondary small-button" type="button" data-action="guest-request-update" data-id="' + escapeHtml(request.id) + '">Save</button></td></tr>';
      }).join("") : emptyRow(6, "No guest requests match these filters.");
    }
  }

  function renderHousekeeping() {
    const roomSelect = document.getElementById("housekeepingRoom");
    if (roomSelect) {
      const selected = roomSelect.value;
      roomSelect.innerHTML = '<option value="">Choose a room</option>' + state.rooms.map(function (room) {
        return '<option value="' + room.id + '">Room ' + escapeHtml(room.number) + " · " + escapeHtml(label(room.status)) + "</option>";
      }).join("");
      roomSelect.value = selected;
    }
    [
      ["housekeepingCleaning", "cleaning"],
      ["housekeepingReady", "available"],
      ["housekeepingInspection", "inspection"]
    ].forEach(function (item) {
      const target = document.getElementById(item[0]);
      if (!target) return;
      const rooms = state.rooms.filter(function (room) { return room.status === item[1]; });
      target.innerHTML = rooms.length ? rooms.map(function (room) {
        return '<span class="room-status-card"><strong>Room ' + escapeHtml(room.number) + "</strong>" + badge(room.status) + "</span>";
      }).join("") : '<span class="muted">No rooms in this group.</span>';
    });

    const table = document.getElementById("housekeepingTasksTable");
    if (!table) return;
    const tasks = state.housekeepingTasks.slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });
    table.innerHTML = tasks.length ? tasks.map(function (task) {
      const room = getRoom(task.roomId);
      const ready = task.status === "completed" && room && room.status === "inspection";
      return "<tr><td>" + (room ? "Room " + escapeHtml(room.number) : "—") + "</td><td>" + escapeHtml(label(task.taskType)) +
        "</td><td>" + escapeHtml(task.notes) + '</td><td><span class="status-pill ' + escapeHtml(task.priority) + '">' + escapeHtml(label(task.priority)) +
        "</span></td><td><span class=\"status-pill " + escapeHtml(task.status) + '">' + escapeHtml(label(task.status)) + "</span></td><td>" +
        '<select class="row-status-select" data-housekeeping-status="' + escapeHtml(task.id) + '">' +
        ["pending", "in_progress", "completed", "cancelled"].map(function (option) {
          return '<option value="' + option + '"' + (task.status === option ? " selected" : "") + ">" + escapeHtml(label(option)) + "</option>";
        }).join("") + '</select> <button class="button-secondary small-button" type="button" data-action="housekeeping-update" data-id="' + escapeHtml(task.id) + '">Save</button>' +
        (ready ? ' <button class="button-primary small-button" type="button" data-action="housekeeping-ready" data-id="' + escapeHtml(task.id) + '">Mark room ready</button>' : "") +
        "</td></tr>";
    }).join("") : emptyRow(6, "No housekeeping tasks have been recorded.");
  }

  function renderInvoicesReceipts() {
    const table = document.getElementById("invoicesTable");
    if (table) {
      const search = ((document.getElementById("invoiceSearch") || {}).value || "").trim().toLowerCase();
      const status = (document.getElementById("invoiceStatusFilter") || {}).value || "all";
      const bookings = state.bookings.filter(function (booking) {
        const searchable = [booking.id, customerName(booking.customerId), roomLabel(booking.roomId)].join(" ").toLowerCase();
        return searchable.includes(search) && (status === "all" || getPaymentStatus(booking) === status);
      }).slice().sort(function (a, b) {
        return String(b.createdAt).localeCompare(String(a.createdAt));
      });
      table.innerHTML = bookings.length ? bookings.map(function (booking) {
        const total = getTotalCharges(booking);
        const paid = Math.max(0, total - getBalance(booking));
        const payments = state.payments.filter(function (payment) {
          return Number(payment.bookingId) === Number(booking.id);
        });
        return "<tr><td>#" + booking.id + "</td><td>" + escapeHtml(customerName(booking.customerId)) +
          "</td><td>" + escapeHtml(roomLabel(booking.roomId)) + "</td><td>" + money(total) + "</td><td>" + money(paid) +
          "</td><td>" + money(getBalance(booking)) + "</td><td>" + badge(getPaymentStatus(booking)) +
          '</td><td><button class="button-secondary small-button" type="button" data-action="invoice-open" data-id="' + booking.id + '">Invoice</button>' +
          (payments.length ? ' <button class="button-secondary small-button" type="button" data-action="payment-receipt" data-id="' + escapeHtml(payments[payments.length - 1].id) + '">Latest receipt</button>' : "") +
          "</td></tr>";
      }).join("") : emptyRow(8, "No bookings have been added.");
    }

    const paymentsTable = document.getElementById("invoicePaymentsTable");
    if (paymentsTable) {
      const payments = state.payments.slice().sort(function (a, b) {
        return String(b.createdAt).localeCompare(String(a.createdAt));
      });
      paymentsTable.innerHTML = payments.length ? payments.map(function (payment) {
        return "<tr><td>" + escapeHtml(payment.id) + "</td><td>#" + escapeHtml(payment.bookingId) + "</td><td>" +
          escapeHtml(customerName((getBooking(payment.bookingId) || {}).customerId)) + "</td><td>" + money(payment.amount) +
          "</td><td>" + escapeHtml(label(payment.method)) + "</td><td>" + escapeHtml(readableDate(payment.date)) +
          '</td><td><button class="button-secondary small-button" type="button" data-action="payment-receipt" data-id="' + escapeHtml(payment.id) + '">Print / reprint</button></td></tr>';
      }).join("") : emptyRow(7, "No payments have been recorded.");
    }
  }

  function renderMaintenanceRequests() {
    const roomSelect = document.getElementById("maintenanceRoom");
    if (roomSelect) {
      const selected = roomSelect.value;
      roomSelect.innerHTML = '<option value="">Common area / no room</option>' + state.rooms.map(function (room) {
        return '<option value="' + room.id + '">Room ' + escapeHtml(room.number) + "</option>";
      }).join("");
      roomSelect.value = selected;
    }
    const table = document.getElementById("maintenanceRequestsTable");
    if (!table) return;
    const search = ((document.getElementById("maintenanceSearch") || {}).value || "").trim().toLowerCase();
    const status = (document.getElementById("maintenanceStatusFilter") || {}).value || "all";
    const requests = state.maintenanceRequests.filter(function (request) {
      const room = getRoom(request.roomId);
      const searchable = [request.id, room ? room.number : "", request.issue, request.details].join(" ").toLowerCase();
      return searchable.includes(search) && (status === "all" || request.status === status);
    }).slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });
    table.innerHTML = requests.length ? requests.map(function (request) {
      const room = getRoom(request.roomId);
      return "<tr><td>#" + escapeHtml(request.id) + "</td><td>" + escapeHtml(readableDate(request.date || request.createdAt)) +
        "</td><td>" + (room ? "Room " + escapeHtml(room.number) : "Common area") +
        "</td><td>" + escapeHtml(request.issue) + "</td><td>" + escapeHtml(request.details) +
        '</td><td><span class="status-pill ' + escapeHtml(request.priority) + '">' + escapeHtml(label(request.priority)) + "</span></td>" +
        '<td><span class="status-pill ' + escapeHtml(request.status) + '">' + escapeHtml(label(request.status)) + "</span></td><td>" +
        '<select class="row-status-select" data-maintenance-status="' + escapeHtml(request.id) + '">' +
        ["pending", "in_progress", "resolved"].map(function (option) {
          return '<option value="' + option + '"' + (request.status === option ? " selected" : "") + ">" + escapeHtml(label(option)) + "</option>";
        }).join("") + '</select> <button class="button-secondary small-button" type="button" data-action="maintenance-update" data-id="' + escapeHtml(request.id) + '">Save</button></td></tr>';
    }).join("") : emptyRow(8, "No maintenance requests have been reported.");
  }

  function renderShiftHandovers() {
    const table = document.getElementById("shiftHandoversTable");
    if (!table) return;
    const handovers = state.shiftHandovers.slice().sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });
    table.innerHTML = handovers.length ? handovers.map(function (handover) {
      return "<tr><td>" + escapeHtml(readableDate(handover.date)) + "</td><td>" + escapeHtml(handover.shift) +
        "</td><td>" + escapeHtml(handover.recordedBy) + '</td><td><span class="status-pill ' + escapeHtml(handover.status) +
        '">' + escapeHtml(label(handover.status)) + "</span></td><td>" +
        '<details class="handover-details"><summary>Read notes</summary><p><strong>Pending tasks:</strong> ' + escapeHtml(handover.pendingTasks || "None") +
        '</p><p><strong>Payments:</strong> ' + escapeHtml(handover.outstandingPayments || "None") +
        '</p><p><strong>Arrivals:</strong> ' + escapeHtml(handover.arrivals || "None") +
        '</p><p><strong>Departures:</strong> ' + escapeHtml(handover.departures || "None") +
        '</p><p><strong>Food orders:</strong> ' + escapeHtml(handover.foodOrders || "None") +
        '</p><p><strong>Complaints / unresolved requests:</strong> ' + escapeHtml(handover.unresolved || "None") +
        '</p><p><strong>Notes:</strong> ' + escapeHtml(handover.notes || "None") + "</p></details>" +
        (handover.status === "pending" ? ' <button class="button-secondary small-button" type="button" data-action="handover-acknowledge" data-id="' + escapeHtml(handover.id) + '">Acknowledge</button>' : "") +
        "</td></tr>";
    }).join("") : emptyRow(5, "No handovers have been recorded.");
  }

  function threadMessages(threadId) {
    return state.messages.filter(function (message) {
      return message.threadId === threadId;
    }).sort(function (a, b) {
      return String(a.createdAt).localeCompare(String(b.createdAt));
    });
  }

  function unreadThreadMessages(threadId, recipientRole) {
    return state.messages.filter(function (message) {
      return message.threadId === threadId && message.recipientRole === recipientRole && !message.read;
    }).length;
  }

  function markThreadRead(threadId, recipientRole) {
    let changed = false;
    state.messages.forEach(function (message) {
      if (message.threadId === threadId && message.recipientRole === recipientRole && !message.read) {
        message.read = true;
        changed = true;
      }
    });
    return changed;
  }

  function renderMessageCounts() {
    const counts = {
      staffMessageCount: state.messages.filter(function (message) {
        return message.audience === "staff" && message.recipientRole === "receptionist" && !message.read;
      }).length,
      customerMessageCount: state.messages.filter(function (message) {
        return message.audience === "customer" && message.recipientRole === "admin" && !message.read;
      }).length
    };
    Object.keys(counts).forEach(function (id) {
      const count = document.getElementById(id);
      if (count) {
        count.textContent = counts[id] > 99 ? "99+" : String(counts[id]);
        count.hidden = counts[id] === 0;
      }
    });
  }

  function messageBubble(message, currentRole) {
    const outgoing = message.senderRole === currentRole;
    return '<article class="message-bubble' + (outgoing ? ' outgoing' : '') + '"><div class="message-meta"><strong>' + escapeHtml(message.sender) + '</strong><time>' + escapeHtml(readableDateTime(message.createdAt)) + '</time></div><p>' + escapeHtml(message.text) + "</p></article>";
  }

  function renderStaffMessages() {
    const selected = staffThreads.find(function (thread) {
      return thread.id === selectedStaffThread;
    }) || staffThreads[0];
    selectedStaffThread = selected.id;
    const threadId = "staff:" + selected.id;
    const list = document.getElementById("staffThreadList");
    const history = document.getElementById("staffMessageHistory");
    const changed = markThreadRead(threadId, "receptionist");

    list.innerHTML = staffThreads.map(function (thread) {
      const id = "staff:" + thread.id;
      const messages = threadMessages(id);
      const latest = messages[messages.length - 1];
      const unread = unreadThreadMessages(id, "receptionist");
      return '<button class="message-thread' + (thread.id === selected.id ? ' active' : '') + '" type="button" data-staff-thread="' + thread.id + '"><span class="thread-avatar">' + thread.initials + '</span><span class="thread-copy"><strong>' + thread.label + '</strong><small>' + escapeHtml(latest ? latest.text : thread.description) + '</small></span>' + (unread ? '<span class="thread-unread">' + unread + '</span>' : '') + "</button>";
    }).join("");

    document.getElementById("staffThreadTitle").textContent = selected.label;
    document.getElementById("staffThreadSubtitle").textContent = selected.description + " · Receptionist team chat";
    const messages = threadMessages(threadId);
    history.innerHTML = messages.length
      ? messages.map(function (message) {
        return messageBubble(message, "receptionist");
      }).join("")
      : '<p class="message-empty">No messages here yet. Start the conversation.</p>';
    history.scrollTop = history.scrollHeight;
    if (changed) {
      persistState();
    }
    renderMessageCounts();
  }

  function renderCustomerMessages() {
    if (!selectedCustomerId || !getCustomer(selectedCustomerId)) {
      selectedCustomerId = state.customers.length ? state.customers[0].id : null;
    }

    const list = document.getElementById("customerThreadList");
    const history = document.getElementById("customerMessageHistory");
    list.innerHTML = state.customers.slice().sort(function (a, b) {
      return a.name.localeCompare(b.name);
    }).map(function (customer) {
      const threadId = "customer:" + customer.id;
      const messages = threadMessages(threadId);
      const latest = messages[messages.length - 1];
      const unread = unreadThreadMessages(threadId, "admin");
      return '<button class="message-thread' + (Number(customer.id) === Number(selectedCustomerId) ? ' active' : '') + '" type="button" data-customer-thread="' + customer.id + '"><span class="thread-avatar">' + escapeHtml(initials(customer.name)) + '</span><span class="thread-copy"><strong>' + escapeHtml(customer.name) + '</strong><small>' + escapeHtml(latest ? latest.text : customer.phone) + '</small></span>' + (unread ? '<span class="thread-unread">' + unread + '</span>' : '') + "</button>";
    }).join("");

    const customer = getCustomer(selectedCustomerId);
    document.getElementById("customerThreadTitle").textContent = customer ? customer.name : "No customer selected";
    document.getElementById("customerThreadSubtitle").textContent = customer ? customer.phone + " · Read-only customer contact" : "No customer is selected.";
    const threadId = customer ? "customer:" + customer.id : "";
    const messages = customer ? threadMessages(threadId) : [];
    history.innerHTML = messages.length
      ? messages.map(function (message) {
        return messageBubble(message, "admin");
      }).join("")
      : '<p class="message-empty">No customer messages in this thread.</p>';
    history.scrollTop = history.scrollHeight;
    const forwardButton = document.querySelector("#customerForwardForm button[type=\"submit\"]");
    const latestCustomerMessage = messages.slice().reverse().find(function (message) {
      return message.senderRole === "customer";
    });
    if (forwardButton) {
      forwardButton.disabled = !latestCustomerMessage || latestCustomerMessage.forwardedToAdmin === true;
    }
    const forwardStatus = document.getElementById("customerForwardStatus");
    if (forwardStatus) {
      forwardStatus.textContent = latestCustomerMessage && latestCustomerMessage.forwardedToAdmin
        ? "Latest customer message forwarded to Admin."
        : "Reception can view and forward; only Admin replies to customers.";
    }
    renderMessageCounts();
  }

  function sendStaffMessage(event) {
    event.preventDefault();
    const contact = staffThreads.find(function (thread) {
      return thread.id === selectedStaffThread;
    });
    const input = document.getElementById("staffMessageInput");
    const text = input.value.trim();
    if (!contact) {
      toast("Choose a staff conversation first.", true);
      return;
    }
    if (!text) {
      toast("Enter a message before sending.", true);
      return;
    }

    state.messages.push({
      id: newId("MSG"),
      audience: "staff",
      threadId: "staff:" + contact.id,
      sender: state.receptionist.name,
      senderRole: "receptionist",
      recipientRole: contact.role,
      text: text,
      createdAt: isoNow(),
      read: true
    });
    event.currentTarget.reset();
    saveAndRender("Staff message saved in this browser.");
  }

  function forwardCustomerMessage(event) {
    event.preventDefault();
    const customer = getCustomer(selectedCustomerId);
    const input = document.getElementById("customerForwardNote");
    const text = input.value.trim();
    if (!customer) {
      toast("Choose a customer conversation first.", true);
      return;
    }
    const inboundMessages = threadMessages("customer:" + customer.id).filter(function (message) {
      return message.senderRole === "customer";
    });
    const customerMessage = inboundMessages[inboundMessages.length - 1];
    if (!customerMessage || customerMessage.forwardedToAdmin) {
      toast("There is no new customer message to forward.", true);
      return;
    }
    customerMessage.forwardedToAdmin = true;
    sendDepartmentMessage("admin", "Customer message from " + customer.name + " (" + (customer.email || customer.phone || "contact on file") + "): " + customerMessage.text + (text ? "\n\nReception note: " + text : ""));
    event.currentTarget.reset();
    saveAndRender("Customer message forwarded to Admin. Customer replies remain Admin-only.");
  }

  function renderNotificationCounts() {
    const unread = state.notifications.filter(function (item) {
      return !item.read;
    }).length;
    ["notificationCount", "topNotificationCount"].forEach(function (id) {
      const count = document.getElementById(id);
      if (count) {
        count.textContent = unread > 99 ? "99+" : String(unread);
        count.hidden = unread === 0;
      }
    });
  }

  function refreshBookingRoomChoices() {
    const customerSelect = document.getElementById("newBookingCustomer");
    const roomSelect = document.getElementById("newBookingRoom");
    const customerValue = customerSelect.value;
    const checkIn = document.getElementById("newBookingCheckIn").value;
    const checkOut = document.getElementById("newBookingCheckOut").value;
    customerSelect.innerHTML = '<option value="">Select a customer</option>' + state.customers.map(function (customer) {
      return '<option value="' + customer.id + '">' + escapeHtml(customer.name) + " · " + escapeHtml(customer.phone) + "</option>";
    }).join("");
    if (state.customers.some(function (customer) {
      return String(customer.id) === customerValue;
    })) {
      customerSelect.value = customerValue;
    }

    const rooms = state.rooms.filter(function (room) {
      if (!checkIn || !checkOut || checkOut <= checkIn) {
        return room.status === "available";
      }
      return roomAvailableForStay(room.id, checkIn, checkOut, null);
    });
    roomSelect.innerHTML = '<option value="">Select an available room</option>' + rooms.map(function (room) {
      return '<option value="' + room.id + '">Room ' + escapeHtml(room.number) + " · " + escapeHtml(label(room.category)) + " · " + money(room.pricePerNight) + "/night</option>";
    }).join("");
  }

  function renderAll() {
    setReceptionistName();
    renderNotificationCounts();
    renderMessageCounts();
    const view = document.body.dataset.page;
    if (view === "dashboard") {
      renderDashboards();
    } else if (view === "bookings") {
      renderBookings();
      refreshBookingRoomChoices();
    } else if (view === "checkins") {
      renderCheckins();
    } else if (view === "checkouts") {
      renderCheckouts();
    } else if (view === "rooms") {
      renderRooms();
    } else if (view === "customers") {
      renderCustomers();
    } else if (view === "payments") {
      renderPaymentOptions();
      renderPayments();
    } else if (view === "food-orders") {
      renderFoodOrders();
    } else if (view === "reports") {
      renderReports();
    } else if (view === "notifications") {
      renderNotifications();
    } else if (view === "staff-messages") {
      renderStaffMessages();
    } else if (view === "customer-messages") {
      renderCustomerMessages();
    } else if (view === "reservations-calendar") {
      renderReservationsCalendar();
    } else if (view === "guest-requests") {
      renderGuestRequests();
    } else if (view === "housekeeping") {
      renderHousekeeping();
    } else if (view === "invoices-receipts") {
      renderInvoicesReceipts();
    } else if (view === "maintenance-requests") {
      renderMaintenanceRequests();
    } else if (view === "shift-handover") {
      renderShiftHandovers();
    }
  }

  function openDialog(id) {
    const dialog = document.getElementById(id);
    if (dialog && typeof dialog.showModal === "function") {
      dialog.showModal();
    }
  }

  function closeDialog(dialog) {
    if (dialog && dialog.open) {
      dialog.close();
    }
  }

  function detailItem(name, value) {
    return '<div class="detail-item"><span>' + escapeHtml(name) + '</span><strong>' + escapeHtml(value) + "</strong></div>";
  }

  function showBookingDetails(bookingId) {
    const booking = getBooking(bookingId);
    if (!booking) {
      toast("That booking could not be found.", true);
      return;
    }

    const customer = getCustomer(booking.customerId) || {};
    const room = getRoom(booking.roomId);
    const paymentHistory = state.payments.filter(function (payment) {
      return Number(payment.bookingId) === Number(booking.id);
    }).sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });
    let historyHtml = paymentHistory.length
      ? paymentHistory.map(function (payment) {
        return '<tr><td>' + escapeHtml(readableDate(payment.date)) + '</td><td>' + money(payment.amount) + '</td><td>' + escapeHtml(label(payment.method)) + '</td><td>' + escapeHtml(payment.reference) + '</td></tr>';
      }).join("")
      : '<tr><td colspan="4" class="empty-row">No payments recorded.</td></tr>';

    const assignmentOptions = state.rooms.filter(function (candidate) {
      return roomAvailableForStay(candidate.id, booking.checkIn, booking.checkOut, booking.id);
    }).map(function (candidate) {
      return '<option value="' + candidate.id + '"' + (Number(candidate.id) === Number(booking.roomId) ? " selected" : "") + '>Room ' + escapeHtml(candidate.number) + " · " + escapeHtml(label(candidate.category)) + "</option>";
    }).join("");
    const canAssign = ["pending", "confirmed"].includes(booking.status);
    const actionButtons = [];
    if (booking.status === "pending") {
      actionButtons.push('<button class="button-primary" type="button" data-action="booking-confirm" data-id="' + booking.id + '"><i class="fa-solid fa-check"></i>Confirm booking</button>');
    }
    if (["pending", "confirmed"].includes(booking.status)) {
      actionButtons.push('<button class="button-danger" type="button" data-action="booking-cancel" data-id="' + booking.id + '"><i class="fa-solid fa-xmark"></i>Cancel booking</button>');
    }
    if (booking.status === "checked_in") {
      actionButtons.push('<button class="button-primary" type="button" data-action="booking-checkout" data-id="' + booking.id + '"><i class="fa-solid fa-key"></i>Check out</button>');
    }
    if (getBalance(booking) > 0 && activeBooking(booking)) {
      actionButtons.push('<button class="button-secondary" type="button" data-action="booking-pay" data-id="' + booking.id + '"><i class="fa-solid fa-wallet"></i>Record payment</button>');
    }

    document.getElementById("bookingDialogTitle").textContent = "Booking #" + booking.id;
    document.getElementById("bookingDialogContent").innerHTML =
      '<div class="detail-grid">' +
      detailItem("Customer", customer.name || "Unknown customer") +
      detailItem("Phone", customer.phone || "Not provided") +
      detailItem("Email", customer.email || "Not provided") +
      detailItem("Room", room ? "Room " + room.number + " · " + label(room.category) : "Unassigned") +
      detailItem("Check-in", readableDate(booking.checkIn)) +
      detailItem("Check-out", readableDate(booking.checkOut)) +
      detailItem("Booking status", label(booking.status)) +
      detailItem("Payment status", label(getPaymentStatus(booking))) +
      detailItem("Room charges", money(booking.totalAmount)) +
      detailItem("Food charges", money(getBookingFoodTotal(booking.id))) +
      detailItem("Total charges", money(getTotalCharges(booking))) +
      detailItem("Paid", money(getPaidAmount(booking.id))) +
      detailItem("Outstanding balance", money(getBalance(booking))) +
      detailItem("Actual check-in", booking.checkedInAt ? readableDateTime(booking.checkedInAt) : "Not checked in") +
      detailItem("Actual check-out", booking.checkedOutAt ? readableDateTime(booking.checkedOutAt) : "Not checked out") +
      "</div>" +
      (canAssign && assignmentOptions
        ? '<form class="inline-assignment" id="assignBookingRoomForm" data-booking-id="' + booking.id + '"><label for="bookingRoomChoice">Assign room</label><select id="bookingRoomChoice" name="roomId">' + assignmentOptions + '</select><button class="button-secondary" type="submit">Save room</button></form>'
        : "") +
      '<h3 class="subsection-title">Payment history</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead><tbody>' + historyHtml + "</tbody></table></div>" +
      '<div class="dialog-actions">' + actionButtons.join("") + "</div>";

    openDialog("bookingDialog");
  }

  function showRoomDetails(roomId) {
    const room = getRoom(roomId);
    if (!room) {
      toast("That room could not be found.", true);
      return;
    }
    const occupantBooking = state.bookings.find(function (booking) {
      return Number(booking.roomId) === Number(room.id) && booking.status === "checked_in";
    });
    const occupant = occupantBooking ? getCustomer(occupantBooking.customerId) : null;
    document.getElementById("roomDialogTitle").textContent = "Room " + room.number;
    document.getElementById("roomDialogContent").innerHTML =
      '<div class="detail-grid">' +
      detailItem("Category", label(room.category)) +
      detailItem("Room type", room.name) +
      detailItem("Current status", label(room.status)) +
      detailItem("Nightly rate", money(room.pricePerNight)) +
      detailItem("Current occupant", occupant ? occupant.name : "No current occupant") +
      detailItem("Booking", occupantBooking ? "#" + occupantBooking.id : "No active check-in") +
      "</div>" +
      (["cleaning", "inspection"].includes(room.status)
        ? '<div class="dialog-actions"><button class="button-primary" type="button" data-action="room-ready" data-id="' + room.id + '"><i class="fa-solid fa-check"></i>Mark room available</button></div>'
        : "");
    openDialog("roomDialog");
  }

  function showCustomerDetails(customerId) {
    const customer = getCustomer(customerId);
    if (!customer) {
      toast("That customer could not be found.", true);
      return;
    }
    const bookings = state.bookings.filter(function (booking) {
      return Number(booking.customerId) === Number(customer.id);
    }).sort(function (a, b) {
      return String(b.createdAt).localeCompare(String(a.createdAt));
    });
    const history = bookings.length
      ? bookings.map(function (booking) {
        return '<tr><td><button class="text-button" type="button" data-action="booking-view" data-id="' + booking.id + '">#' + booking.id + '</button></td><td>' + escapeHtml(readableDate(booking.checkIn)) + ' - ' + escapeHtml(readableDate(booking.checkOut)) + '</td><td>' + escapeHtml(roomLabel(booking.roomId)) + '</td><td>' + badge(booking.status) + '</td><td>' + money(getBalance(booking)) + '</td></tr>';
      }).join("")
      : '<tr><td colspan="5" class="empty-row">No bookings for this customer.</td></tr>';

    document.getElementById("customerDialogTitle").textContent = customer.name;
    document.getElementById("customerDialogContent").innerHTML =
      '<form class="form-grid customer-edit-form" id="editCustomerForm" data-customer-id="' + customer.id + '">' +
      '<label><span>Full name</span><input name="name" value="' + escapeHtml(customer.name) + '" required maxlength="80"></label>' +
      '<label><span>Phone</span><input name="phone" value="' + escapeHtml(customer.phone) + '" required></label>' +
      '<label><span>Email</span><input name="email" type="email" value="' + escapeHtml(customer.email || "") + '"></label>' +
      '<div class="form-actions"><button class="button-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Save customer</button></div></form>' +
      '<h3 class="subsection-title">Booking and balance history</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Booking</th><th>Stay</th><th>Room</th><th>Status</th><th>Balance</th></tr></thead><tbody>' + history + "</tbody></table></div>";
    openDialog("customerDialog");
  }

  function confirmBooking(bookingId) {
    const booking = getBooking(bookingId);
    if (!booking || !["pending", "confirmed"].includes(booking.status)) {
      toast("Only pending or confirmed bookings can be confirmed.", true);
      return false;
    }
    if (!roomAvailableForStay(booking.roomId, booking.checkIn, booking.checkOut, booking.id)) {
      toast("The assigned room is not available for these dates. Assign another room first.", true);
      return false;
    }
    if (booking.status === "confirmed") {
      toast("This booking is already confirmed.", true);
      return false;
    }
    if (!window.confirm("Confirm booking #" + booking.id + " for " + customerName(booking.customerId) + "? Room availability will be checked.")) {
      return false;
    }
    booking.status = "confirmed";
    addNotification("Booking confirmed", "Booking #" + booking.id + " for " + customerName(booking.customerId) + " was confirmed.", "booking", booking.id);
    saveAndRender("Booking #" + booking.id + " confirmed.");
    return true;
  }

  function cancelBooking(bookingId) {
    const booking = getBooking(bookingId);
    if (!booking || !["pending", "confirmed"].includes(booking.status)) {
      toast("Only pending or confirmed bookings can be cancelled.", true);
      return;
    }
    if (!window.confirm("Cancel booking #" + booking.id + "? This demo action can be reversed only by creating a new booking.")) {
      return;
    }
    booking.status = "cancelled";
    booking.cancelledAt = isoNow();
    addNotification("Booking cancelled", "Booking #" + booking.id + " was cancelled at the front desk.", "booking", booking.id);
    saveAndRender("Booking #" + booking.id + " cancelled.");
    closeDialog(document.getElementById("bookingDialog"));
  }

  function checkInBooking(bookingId) {
    let booking = getBooking(bookingId);
    if (!booking) {
      toast("That booking could not be found.", true);
      return;
    }
    if (booking.status === "pending") {
      if (!confirmBooking(bookingId)) {
        return;
      }
      booking = getBooking(bookingId);
    }
    if (booking.status !== "confirmed") {
      toast("Only a confirmed booking can be checked in.", true);
      return;
    }
    if (booking.checkIn > today) {
      toast("This guest is not expected to arrive until " + readableDate(booking.checkIn) + ".", true);
      return;
    }
    const room = getRoom(booking.roomId);
    if (!room || !roomAvailableForStay(booking.roomId, booking.checkIn, booking.checkOut, booking.id)) {
      toast("The assigned room is not available. Review the room assignment first.", true);
      return;
    }

    const balance = getBalance(booking);
    if (balance > 0 && !window.confirm("There is an outstanding balance of " + money(balance) + ". Confirm that you are authorized to check in this guest with a balance due?")) {
      return;
    }
    if (!window.confirm("Complete check-in for " + customerName(booking.customerId) + " in room " + room.number + "?")) {
      return;
    }

    booking.status = "checked_in";
    booking.checkedInAt = isoNow();
    if (balance > 0) {
      booking.checkInBalanceException = "Authorized in the receptionist demo on " + booking.checkedInAt;
    }
    addNotification("Guest checked in", customerName(booking.customerId) + " checked in to room " + room.number + ".", "arrival", booking.id, room.id);
    saveAndRender(customerName(booking.customerId) + " checked in.");
    closeDialog(document.getElementById("bookingDialog"));
  }

  function checkOutBooking(bookingId) {
    const booking = getBooking(bookingId);
    if (!booking || booking.status !== "checked_in") {
      toast("Only a checked-in guest can check out.", true);
      return;
    }
    const balance = getBalance(booking);
    if (balance > 0) {
      toast("Settle the outstanding balance of " + money(balance) + " before completing check-out.", true);
      navigateToView("payments", { bookingId: booking.id });
      return;
    }
    const room = getRoom(booking.roomId);
    const roomCharges = Number(booking.totalAmount || 0);
    const foodCharges = getBookingFoodTotal(booking.id);
    const totalCharges = getTotalCharges(booking);
    const totalPaid = getPaidAmount(booking.id);
    const billingSummary = [
      "Final billing summary for " + customerName(booking.customerId) + ":",
      "Room charges: " + money(roomCharges),
      "Food charges: " + money(foodCharges),
      "Total: " + money(totalCharges),
      "Payments received: " + money(totalPaid),
      "Outstanding balance: " + money(balance),
      "",
      "Complete check-out and mark room " + (room ? room.number : "") + " Cleaning?"
    ].join("\n");
    if (!window.confirm(billingSummary)) {
      return;
    }
    booking.status = "checked_out";
    booking.checkedOutAt = isoNow();
    if (room) {
      room.status = "cleaning";
    }
    addNotification("Guest checked out", customerName(booking.customerId) + " checked out. Room " + (room ? room.number : "") + " is now awaiting cleaning.", "departure", booking.id, booking.roomId);
    saveAndRender("Check-out completed. The room is marked Cleaning.");
    closeDialog(document.getElementById("bookingDialog"));
  }

  function updatePaymentBalance() {
    const booking = getBooking(document.getElementById("paymentBooking").value);
    const output = document.getElementById("paymentBalance");
    const amountInput = document.getElementById("paymentAmount");
    if (!booking) {
      output.textContent = "Choose a booking";
      amountInput.removeAttribute("max");
      return;
    }
    const balance = getBalance(booking);
    output.textContent = money(balance) + " due · " + label(getPaymentStatus(booking));
    amountInput.max = balance.toFixed(2);
  }

  function newId(prefix) {
    return prefix + "-" + Date.now().toString(36).toUpperCase() + "-" + Math.random().toString(36).slice(2, 6).toUpperCase();
  }

  function sendDepartmentMessage(role, text) {
    state.messages.push({
      id: newId("MSG"),
      audience: "staff",
      threadId: "staff:" + role,
      sender: state.receptionist.name,
      senderRole: "receptionist",
      recipientRole: role,
      text: text,
      createdAt: isoNow(),
      read: false
    });
  }

  function createGuestRequest(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const guestName = document.getElementById("guestRequestName").value.trim();
    const bookingValue = document.getElementById("guestRequestBooking").value;
    const requestType = document.getElementById("guestRequestType").value;
    const details = document.getElementById("guestRequestDetails").value.trim();
    if (!guestName || !requestType || !details) {
      toast("Enter the guest, request type, and request details.", true);
      return;
    }
    const request = {
      id: newId("REQ"),
      bookingId: bookingValue ? Number(bookingValue) : null,
      guestName: guestName,
      requestType: requestType,
      details: details,
      status: "pending",
      createdAt: isoNow()
    };
    state.guestRequests.push(request);
    if (requestType === "room_service") {
      sendDepartmentMessage("chef", "Room service request from " + guestName + (request.bookingId ? " (booking #" + request.bookingId + ")" : "") + ": " + details);
    } else if (requestType === "complaint") {
      sendDepartmentMessage("admin", "Guest complaint from " + guestName + (request.bookingId ? " (booking #" + request.bookingId + ")" : "") + ": " + details);
    }
    form.reset();
    saveAndRender("Guest request recorded.");
  }

  function createHousekeepingTask(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const roomId = Number(document.getElementById("housekeepingRoom").value);
    const taskType = document.getElementById("housekeepingTaskType").value;
    const notes = document.getElementById("housekeepingNotes").value.trim();
    const priority = document.getElementById("housekeepingPriority").value;
    const room = getRoom(roomId);
    if (!room || !taskType || !notes) {
      toast("Choose a room and enter the housekeeping task details.", true);
      return;
    }
    const occupied = state.bookings.some(function (booking) {
      return Number(booking.roomId) === roomId && booking.status === "checked_in";
    });
    const task = {
      id: newId("HK"),
      roomId: roomId,
      taskType: taskType,
      notes: notes,
      priority: priority,
      status: "pending",
      createdAt: isoNow()
    };
    state.housekeepingTasks.push(task);
    if (!occupied && room.status !== "maintenance") {
      room.status = "cleaning";
    }
    sendDepartmentMessage("housekeeping", "Room " + room.number + " housekeeping task (" + label(priority) + "): " + taskType + " — " + notes);
    form.reset();
    saveAndRender("Housekeeping task assigned to the shared task list.");
  }

  function createMaintenanceRequest(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const roomValue = document.getElementById("maintenanceRoom").value;
    const issueDate = document.getElementById("maintenanceDate").value;
    const issue = document.getElementById("maintenanceIssue").value.trim();
    const details = document.getElementById("maintenanceDetails").value.trim();
    const priority = document.getElementById("maintenancePriority").value;
    const room = roomValue ? getRoom(Number(roomValue)) : null;
    if (!issue || !issueDate || !details || (roomValue && !room)) {
      toast("Enter the report date and issue details, and choose a valid room.", true);
      return;
    }
    const request = {
      id: newId("MNT"),
      roomId: room ? room.id : null,
      date: issueDate,
      issue: issue,
      details: details,
      priority: priority,
      status: "pending",
      createdAt: isoNow()
    };
    state.maintenanceRequests.push(request);
    if (room) {
      room.status = "maintenance";
    }
    sendDepartmentMessage("maintenance", (room ? "Room " + room.number + " — " : "") + issue + " (" + label(priority) + "): " + details);
    form.reset();
    document.getElementById("maintenanceDate").value = today;
    saveAndRender("Maintenance issue recorded; linked room is marked unavailable.");
  }

  function createShiftHandover(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const handover = {
      id: newId("SHIFT"),
      shift: document.getElementById("handoverShift").value,
      date: document.getElementById("handoverDate").value,
      pendingTasks: document.getElementById("handoverPendingTasks").value.trim(),
      outstandingPayments: document.getElementById("handoverPayments").value.trim(),
      arrivals: document.getElementById("handoverArrivals").value.trim(),
      departures: document.getElementById("handoverDepartures").value.trim(),
      foodOrders: document.getElementById("handoverFoodOrders").value.trim(),
      unresolved: document.getElementById("handoverUnresolved").value.trim(),
      notes: document.getElementById("handoverNotes").value.trim(),
      recordedBy: state.receptionist.name,
      status: "pending",
      createdAt: isoNow()
    };
    if (!handover.shift || !handover.date) {
      toast("Choose the shift and handover date.", true);
      return;
    }
    state.shiftHandovers.push(handover);
    form.reset();
    document.getElementById("handoverDate").value = today;
    saveAndRender("Shift handover saved for the next receptionist.");
  }

  function prefillShiftHandover() {
    const pending = state.guestRequests.filter(function (request) {
      return request.status !== "completed";
    }).map(function (request) {
      return request.guestName + ": " + request.requestType + " — " + request.details;
    });
    const unpaid = state.bookings.filter(activeBooking).filter(function (booking) {
      return getBalance(booking) > 0;
    }).map(function (booking) {
      return customerName(booking.customerId) + " · booking #" + booking.id + " · " + money(getBalance(booking));
    });
    const arrivals = state.bookings.filter(function (booking) {
      return ["pending", "confirmed"].includes(booking.status) && booking.checkIn >= today;
    }).map(function (booking) {
      return readableDate(booking.checkIn) + " · " + customerName(booking.customerId) + " · " + roomLabel(booking.roomId);
    });
    const departures = state.bookings.filter(function (booking) {
      return booking.status === "checked_in" && booking.checkOut >= today;
    }).map(function (booking) {
      return readableDate(booking.checkOut) + " · " + customerName(booking.customerId) + " · " + roomLabel(booking.roomId);
    });
    document.getElementById("handoverPendingTasks").value = pending.join("\n") || "No pending guest requests.";
    document.getElementById("handoverPayments").value = unpaid.join("\n") || "No outstanding booking balances.";
    document.getElementById("handoverArrivals").value = arrivals.join("\n") || "No expected arrivals.";
    document.getElementById("handoverDepartures").value = departures.join("\n") || "No expected departures.";
    document.getElementById("handoverFoodOrders").value = state.foodOrders.filter(function (order) {
      return !["delivered", "cancelled"].includes(order.status);
    }).map(function (order) {
      const booking = getBooking(order.bookingId);
      const room = booking && getRoom(booking.roomId);
      return "Order #" + order.id + (room ? " · Room " + room.number : "") + " · " + label(order.status);
    }).join("\n") || "No open food orders.";
    const unresolved = state.guestRequests.filter(function (request) {
      return request.status !== "completed" && request.requestType === "complaint";
    }).map(function (request) {
      return request.guestName + ": " + request.details;
    }).concat(state.maintenanceRequests.filter(function (request) {
      return request.status !== "resolved";
    }).map(function (request) {
      const room = getRoom(request.roomId);
      return (room ? "Room " + room.number + ": " : "") + request.issue;
    }));
    document.getElementById("handoverUnresolved").value = unresolved.join("\n") || "No unresolved complaints or maintenance requests.";
  }

  function assignRoom(form) {
    const booking = getBooking(form.dataset.bookingId);
    const roomId = Number(new FormData(form).get("roomId"));
    if (!booking || !["pending", "confirmed"].includes(booking.status)) {
      toast("This booking can no longer be assigned a room.", true);
      return;
    }
    if (!roomAvailableForStay(roomId, booking.checkIn, booking.checkOut, booking.id)) {
      toast("That room is not available for the selected dates.", true);
      return;
    }
    booking.roomId = roomId;
    saveAndRender("Room assignment saved.");
    showBookingDetails(booking.id);
  }

  function recordPayment(event) {
    event.preventDefault();
    const booking = getBooking(document.getElementById("paymentBooking").value);
    const amount = Number(document.getElementById("paymentAmount").value);
    const method = document.getElementById("paymentMethod").value;
    let reference = document.getElementById("paymentReference").value.trim();
    const paymentDate = document.getElementById("paymentDate").value;

    if (!booking || !activeBooking(booking)) {
      toast("Choose an active booking with an outstanding balance.", true);
      return;
    }
    if (!Number.isFinite(amount) || amount <= 0) {
      toast("Enter a payment amount greater than zero.", true);
      return;
    }
    if (!method || !paymentDate) {
      toast("Choose a payment method and date.", true);
      return;
    }
    if (amount > getBalance(booking) + 0.001) {
      toast("Payment exceeds the outstanding balance of " + money(getBalance(booking)) + ".", true);
      return;
    }
    if (method !== "cash" && !reference) {
      toast("Enter the transaction reference for this payment method.", true);
      return;
    }
    if (method === "cash" && !reference) {
      reference = "CASH-" + Date.now().toString(36).toUpperCase();
    }
    if (state.payments.some(function (payment) {
      return payment.reference.toLowerCase() === reference.toLowerCase();
    })) {
      toast("That transaction reference has already been recorded.", true);
      return;
    }
    if (!document.getElementById("paymentVerified").checked) {
      toast("Confirm receipt before recording this demo payment.", true);
      return;
    }
    if (!window.confirm("Record " + money(amount) + " by " + label(method) + " for booking #" + booking.id + "? This is a simulated confirmation only.")) {
      return;
    }

    const payment = {
      id: newId("RCPT"),
      bookingId: booking.id,
      amount: Math.round(amount * 100) / 100,
      method: method,
      reference: reference,
      date: paymentDate,
      recordedBy: state.receptionist.name,
      createdAt: isoNow()
    };
    state.payments.push(payment);
    addNotification("Payment recorded", money(payment.amount) + " was recorded for booking #" + booking.id + ".", "payment", booking.id);
    document.getElementById("paymentForm").reset();
    document.getElementById("paymentDate").value = today;
    saveAndRender("Demo payment recorded. No live payment verification was performed.");
    showReceipt(payment.id);
  }

  function showReceipt(paymentId) {
    const payment = state.payments.find(function (item) {
      return item.id === paymentId;
    });
    if (!payment) {
      toast("The receipt could not be found.", true);
      return;
    }
    const booking = getBooking(payment.bookingId) || {};
    const customer = getCustomer(booking.customerId) || {};
    const room = getRoom(booking.roomId);
    const receiptContent = document.getElementById("receiptContent");
    document.getElementById("receiptTitle").textContent = payment.id;
    receiptContent.innerHTML =
      '<article class="receipt-paper">' +
      '<header class="receipt-brand"><img src="../img/starianlogo.png" alt=""><div><h2>Starian Hotel</h2><p>Relax · Dine · Enjoy</p></div></header>' +
      '<h3>Payment receipt</h3>' +
      '<div class="receipt-lines">' +
      '<div class="receipt-line"><span>Receipt number</span><strong>' + escapeHtml(payment.id) + '</strong></div>' +
      '<div class="receipt-line"><span>Customer</span><strong>' + escapeHtml(customer.name || "Unknown customer") + '</strong></div>' +
      '<div class="receipt-line"><span>Booking ID</span><strong>#' + escapeHtml(payment.bookingId) + '</strong></div>' +
      '<div class="receipt-line"><span>Room</span><strong>' + escapeHtml(room ? room.number : "Not assigned") + '</strong></div>' +
      '<div class="receipt-line"><span>Room charges</span><strong>' + money(booking.totalAmount || 0) + '</strong></div>' +
      '<div class="receipt-line"><span>Food charges</span><strong>' + money(getBookingFoodTotal(payment.bookingId)) + '</strong></div>' +
      '<div class="receipt-line"><span>Payment amount</span><strong>' + money(payment.amount) + '</strong></div>' +
      '<div class="receipt-line"><span>Payment method</span><strong>' + escapeHtml(label(payment.method)) + '</strong></div>' +
      '<div class="receipt-line"><span>Reference</span><strong>' + escapeHtml(payment.reference) + '</strong></div>' +
      '<div class="receipt-line"><span>Payment date</span><strong>' + escapeHtml(readableDate(payment.date)) + '</strong></div>' +
      '<div class="receipt-line"><span>Outstanding balance</span><strong>' + money(booking.id ? getBalance(booking) : 0) + '</strong></div>' +
      '<div class="receipt-line"><span>Payment status</span><strong>' + escapeHtml(booking.id ? label(getPaymentStatus(booking)) : "Unknown") + '</strong></div>' +
      '<div class="receipt-line"><span>Recorded by</span><strong>' + escapeHtml(payment.recordedBy) + '</strong></div>' +
      "</div><p>Payment confirmation shown here is a frontend demonstration only.</p></article>";
    openDialog("receiptDialog");
  }

  function showInvoice(bookingId) {
    const booking = getBooking(bookingId);
    if (!booking) {
      toast("The booking invoice could not be found.", true);
      return;
    }
    const customer = getCustomer(booking.customerId) || {};
    const room = getRoom(booking.roomId);
    const payments = state.payments.filter(function (payment) {
      return Number(payment.bookingId) === Number(booking.id);
    }).sort(function (a, b) {
      return String(a.createdAt).localeCompare(String(b.createdAt));
    });
    const content = document.getElementById("invoiceContent");
    const title = document.getElementById("invoiceDialogTitle");
    if (!content || !title) {
      toast("Invoice preview is unavailable on this page.", true);
      return;
    }
    title.textContent = "Invoice · Booking #" + booking.id;
    content.innerHTML = '<article class="invoice-paper"><header class="receipt-brand"><img src="../img/starianlogo.png" alt=""><div><h2>Starian Hotel</h2><p>Relax · Dine · Enjoy</p></div></header>' +
      "<h3>Booking invoice</h3>" +
      '<div class="receipt-line"><span>Customer</span><strong>' + escapeHtml(customer.name || "Unknown customer") + "</strong></div>" +
      '<div class="receipt-line"><span>Booking</span><strong>#' + booking.id + "</strong></div>" +
      '<div class="receipt-line"><span>Room / dates</span><strong>' + escapeHtml(room ? room.number : "Not assigned") + " · " + escapeHtml(readableDate(booking.checkIn)) + " – " + escapeHtml(readableDate(booking.checkOut)) + "</strong></div>" +
      '<div class="receipt-line"><span>Room charges</span><strong>' + money(booking.totalAmount || 0) + "</strong></div>" +
      '<div class="receipt-line"><span>Food charges</span><strong>' + money(getBookingFoodTotal(booking.id)) + "</strong></div>" +
      '<div class="receipt-line"><span>Total</span><strong>' + money(getTotalCharges(booking)) + "</strong></div>" +
      '<div class="receipt-line"><span>Paid</span><strong>' + money(getPaidAmount(booking.id)) + "</strong></div>" +
      '<div class="receipt-line"><span>Outstanding balance</span><strong>' + money(getBalance(booking)) + "</strong></div>" +
      '<div class="receipt-line"><span>Payment status</span><strong>' + escapeHtml(label(getPaymentStatus(booking))) + "</strong></div>" +
      (payments.length ? "<h4>Recorded payments</h4>" + payments.map(function (payment) {
        return '<div class="receipt-line"><span>' + escapeHtml(readableDate(payment.date)) + " · " + escapeHtml(label(payment.method)) +
          "</span><strong>" + money(payment.amount) + "</strong></div>";
      }).join("") : "<p>No payments have been recorded for this booking.</p>") +
      "</article>";
    openDialog("invoiceDialog");
  }

  function openNotification(notificationId) {
    const notification = state.notifications.find(function (item) {
      return item.id === notificationId;
    });
    if (!notification) {
      toast("That notification could not be found.", true);
      return;
    }
    notification.read = true;
    persistState();
    if (notification.bookingId) {
      navigateToView("bookings", { bookingId: notification.bookingId });
    } else if (notification.roomId) {
      navigateToView("rooms", { roomId: notification.roomId });
    } else {
      renderNotifications();
    }
  }

  function registerCustomer(event) {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    const name = String(formData.get("name") || "").trim();
    const phone = String(formData.get("phone") || "").trim();
    const email = String(formData.get("email") || "").trim();
    if (!name || !phone) {
      toast("Enter the customer's name and phone number.", true);
      return;
    }
    const normalizedEmail = email.toLowerCase();
    const normalizedPhone = phone.replace(/\D/g, "");
    const duplicate = state.customers.some(function (customer) {
      return (normalizedEmail && String(customer.email || "").toLowerCase() === normalizedEmail) ||
        String(customer.phone || "").replace(/\D/g, "") === normalizedPhone;
    });
    if (duplicate) {
      toast("A customer with that phone number or email is already registered.", true);
      return;
    }
    const nextId = Math.max.apply(null, state.customers.map(function (customer) {
      return Number(customer.id);
    }).concat([500])) + 1;
    state.customers.push({ id: nextId, name: name, phone: phone, email: email });
    event.currentTarget.reset();
    saveAndRender("Walk-in customer registered.");
  }

  function saveCustomerEdit(event) {
    event.preventDefault();
    const form = event.target;
    const customer = getCustomer(form.dataset.customerId);
    if (!customer) {
      toast("That customer could not be found.", true);
      return;
    }
    const formData = new FormData(form);
    const name = String(formData.get("name") || "").trim();
    const phone = String(formData.get("phone") || "").trim();
    const email = String(formData.get("email") || "").trim();
    if (!name || !phone) {
      toast("Name and phone number are required.", true);
      return;
    }
    const duplicate = state.customers.some(function (other) {
      if (Number(other.id) === Number(customer.id)) {
        return false;
      }
      return (email && String(other.email || "").toLowerCase() === email.toLowerCase()) ||
        String(other.phone || "").replace(/\D/g, "") === phone.replace(/\D/g, "");
    });
    if (duplicate) {
      toast("Another customer already has that phone number or email.", true);
      return;
    }
    customer.name = name;
    customer.phone = phone;
    customer.email = email;
    saveAndRender("Customer profile updated.");
    showCustomerDetails(customer.id);
  }

  function createBooking(event) {
    event.preventDefault();
    const customerId = Number(document.getElementById("newBookingCustomer").value);
    const roomId = Number(document.getElementById("newBookingRoom").value);
    const checkIn = document.getElementById("newBookingCheckIn").value;
    const checkOut = document.getElementById("newBookingCheckOut").value;
    const room = getRoom(roomId);
    const customer = getCustomer(customerId);

    if (!customer || !room || !checkIn || !checkOut || checkOut <= checkIn) {
      toast("Choose a customer, available room and valid stay dates.", true);
      return;
    }
    if (!roomAvailableForStay(roomId, checkIn, checkOut, null)) {
      toast("That room is not available for the selected dates.", true);
      refreshBookingRoomChoices();
      return;
    }
    if (!window.confirm("Create a pending booking for " + customer.name + " in room " + room.number + "?")) {
      return;
    }

    const nextId = Math.max.apply(null, state.bookings.map(function (booking) {
      return Number(booking.id);
    }).concat([6100])) + 1;
    const nights = Math.round((new Date(checkOut + "T00:00:00") - new Date(checkIn + "T00:00:00")) / 86400000);
    const booking = {
      id: nextId,
      customerId: customer.id,
      roomId: room.id,
      checkIn: checkIn,
      checkOut: checkOut,
      totalAmount: nights * Number(room.pricePerNight),
      status: "pending",
      createdAt: isoNow(),
      checkedInAt: "",
      checkedOutAt: ""
    };
    state.bookings.push(booking);
    addNotification("New booking created", "A pending booking #" + booking.id + " was created for " + customer.name + ".", "booking", booking.id);
    event.currentTarget.reset();
    document.getElementById("newBookingCheckIn").value = today;
    document.getElementById("newBookingCheckOut").value = dateOffset(1);
    saveAndRender("Booking #" + booking.id + " created as Pending.");
  }

  function saveProfile(event) {
    event.preventDefault();
    const name = document.getElementById("profileNameInput").value.trim();
    const email = document.getElementById("profileEmailInput").value.trim();
    if (!name) {
      toast("Enter the receptionist name.", true);
      return;
    }
    state.receptionist.name = name;
    state.receptionist.email = email;
    saveAndRender("Demo profile saved.");
  }

  function handleAction(action, id) {
    if (action === "booking-view") {
      showBookingDetails(id);
    } else if (action === "booking-confirm") {
      const changed = confirmBooking(id);
      if (changed && document.getElementById("bookingDialog").open) {
        showBookingDetails(id);
      }
    } else if (action === "booking-cancel") {
      cancelBooking(id);
    } else if (action === "booking-checkin") {
      checkInBooking(id);
    } else if (action === "booking-checkout") {
      checkOutBooking(id);
    } else if (action === "booking-pay") {
      const booking = getBooking(id);
      if (booking) {
        navigateToView("payments", { bookingId: booking.id });
      }
    } else if (action === "room-view") {
      showRoomDetails(id);
    } else if (action === "room-ready") {
      const room = getRoom(id);
      const activeTask = room && state.housekeepingTasks.some(function (task) {
        return Number(task.roomId) === Number(room.id) && ["pending", "in_progress"].includes(task.status);
      });
      if (room && ["cleaning", "inspection"].includes(room.status) && !activeTask && window.confirm("Mark room " + room.number + " as Available?")) {
        room.status = "available";
        saveAndRender("Room " + room.number + " is now available.");
        closeDialog(document.getElementById("roomDialog"));
      } else if (room && activeTask) {
        toast("Complete the active housekeeping task before marking this room available.", true);
      }
    } else if (action === "customer-view") {
      showCustomerDetails(id);
    } else if (action === "payment-receipt") {
      showReceipt(id);
    } else if (action === "invoice-open") {
      showInvoice(id);
    } else if (action === "guest-request-update") {
      const request = state.guestRequests.find(function (item) { return String(item.id) === String(id); });
      const status = document.querySelector('[data-request-status="' + id + '"]');
      if (request && status && ["pending", "processing", "completed"].includes(status.value)) {
        request.status = status.value;
        saveAndRender("Guest request status updated.");
      }
    } else if (action === "housekeeping-update") {
      const task = state.housekeepingTasks.find(function (item) { return String(item.id) === String(id); });
      const status = document.querySelector('[data-housekeeping-status="' + id + '"]');
      if (task && status && ["pending", "in_progress", "completed", "cancelled"].includes(status.value)) {
        const room = getRoom(task.roomId);
        task.status = status.value;
        const occupied = state.bookings.some(function (booking) {
          return Number(booking.roomId) === Number(task.roomId) && booking.status === "checked_in";
        });
        const activeTask = state.housekeepingTasks.some(function (item) {
          return Number(item.roomId) === Number(task.roomId) && ["pending", "in_progress"].includes(item.status);
        });
        const completedTask = state.housekeepingTasks.some(function (item) {
          return Number(item.roomId) === Number(task.roomId) && item.status === "completed";
        });
        if (room && room.status !== "maintenance" && !occupied) {
          room.status = activeTask ? "cleaning" : completedTask ? "inspection" : "available";
        }
        saveAndRender("Housekeeping status updated.");
      }
    } else if (action === "housekeeping-ready") {
      const task = state.housekeepingTasks.find(function (item) { return String(item.id) === String(id); });
      const room = task && getRoom(task.roomId);
      const otherOpenTask = task && state.housekeepingTasks.some(function (item) {
        return Number(item.roomId) === Number(task.roomId) && item.id !== task.id && ["pending", "in_progress"].includes(item.status);
      });
      if (task && room && task.status === "completed" && room.status === "inspection" && !otherOpenTask) {
        room.status = "available";
        saveAndRender("Room " + room.number + " passed inspection and is ready.");
      } else {
        toast("Complete other active room tasks before marking this room ready.", true);
      }
    } else if (action === "maintenance-update") {
      const request = state.maintenanceRequests.find(function (item) { return String(item.id) === String(id); });
      const status = document.querySelector('[data-maintenance-status="' + id + '"]');
      if (request && status && ["pending", "in_progress", "resolved"].includes(status.value)) {
        request.status = status.value;
        const room = getRoom(request.roomId);
        if (room) {
          room.status = status.value === "resolved" ? "available" : "maintenance";
        }
        saveAndRender("Maintenance request status updated.");
      }
    } else if (action === "handover-acknowledge") {
      const handover = state.shiftHandovers.find(function (item) { return String(item.id) === String(id); });
      if (handover && handover.status === "pending") {
        handover.status = "acknowledged";
        handover.acknowledgedBy = state.receptionist.name;
        handover.acknowledgedAt = isoNow();
        saveAndRender("Handover acknowledged.");
      }
    } else if (action === "handover-prefill") {
      prefillShiftHandover();
      toast("Current arrivals, balances, requests, and maintenance issues added to the handover form.");
    } else if (action === "invoice-print") {
      document.body.classList.add("invoice-printing");
      window.print();
      window.setTimeout(function () { document.body.classList.remove("invoice-printing"); }, 500);
    } else if (action === "notification-open") {
      openNotification(id);
    } else if (action === "notification-read") {
      const notification = state.notifications.find(function (item) {
        return item.id === id;
      });
      if (notification) {
        notification.read = true;
        saveAndRender();
      }
    }
  }

  function bindEvents() {
    function listen(id, eventName, handler) {
      const element = document.getElementById(id);
      if (element) {
        element.addEventListener(eventName, handler);
      }
    }

    document.addEventListener("click", function (event) {
      const staffThread = event.target.closest("[data-staff-thread]");
      if (staffThread) {
        selectedStaffThread = staffThread.dataset.staffThread;
        renderStaffMessages();
        return;
      }

      const customerThread = event.target.closest("[data-customer-thread]");
      if (customerThread) {
        selectedCustomerId = Number(customerThread.dataset.customerThread);
        renderCustomerMessages();
        return;
      }

      const viewLink = event.target.closest("[data-view]");
      if (viewLink) {
        return;
      }

      const openView = event.target.closest("[data-open-view]");
      if (openView) {
        event.preventDefault();
        navigateToView(openView.dataset.openView);
        return;
      }

      const actionButton = event.target.closest("[data-action]");
      if (actionButton) {
        handleAction(actionButton.dataset.action, actionButton.dataset.id);
        return;
      }

      if (event.target.closest("[data-close-dialog]")) {
        closeDialog(event.target.closest("dialog"));
      }
    });

    listen("mobileMenuButton", "click", function () {
      const isOpen = elements.sidebar.classList.toggle("open");
      elements.sidebarScrim.hidden = !isOpen;
      elements.mobileMenuButton.setAttribute("aria-expanded", String(isOpen));
      elements.mobileMenuButton.setAttribute("aria-label", isOpen ? "Close navigation" : "Open navigation");
    });
    listen("sidebarScrim", "click", closeSidebar);

    listen("openNotifications", "click", function () {
      navigateToView("notifications");
    });
    listen("markAllNotifications", "click", function () {
      state.notifications.forEach(function (item) {
        item.read = true;
      });
      saveAndRender("All notifications marked as read.");
    });

    ["bookingSearch", "bookingStatusFilter", "bookingDateFilter"].forEach(function (id) {
      listen(id, "input", renderBookings);
      listen(id, "change", renderBookings);
    });
    listen("clearBookingFilters", "click", function () {
      document.getElementById("bookingSearch").value = "";
      document.getElementById("bookingStatusFilter").value = "all";
      document.getElementById("bookingDateFilter").value = "";
      renderBookings();
    });
    listen("checkinSearch", "input", renderCheckins);
    listen("checkoutSearch", "input", renderCheckouts);
    listen("customerSearch", "input", renderCustomers);
    listen("paymentSearch", "input", renderPayments);
    listen("foodOrderSearch", "input", renderFoodOrders);
    listen("foodOrderStatusFilter", "change", renderFoodOrders);
    listen("calendarPeriod", "change", renderReservationsCalendar);
    listen("calendarDate", "change", renderReservationsCalendar);
    listen("guestRequestSearch", "input", renderGuestRequests);
    listen("guestRequestStatusFilter", "change", renderGuestRequests);
    listen("invoiceSearch", "input", renderInvoicesReceipts);
    listen("invoiceStatusFilter", "change", renderInvoicesReceipts);
    listen("maintenanceSearch", "input", renderMaintenanceRequests);
    listen("maintenanceStatusFilter", "change", renderMaintenanceRequests);
    listen("paymentBooking", "change", updatePaymentBalance);
    listen("reportDate", "change", renderReports);
    listen("newBookingCheckIn", "change", refreshBookingRoomChoices);
    listen("newBookingCheckOut", "change", refreshBookingRoomChoices);

    listen("newCustomerForm", "submit", registerCustomer);
    listen("newBookingForm", "submit", createBooking);
    listen("paymentForm", "submit", recordPayment);
    listen("profileForm", "submit", saveProfile);
    listen("staffMessageForm", "submit", sendStaffMessage);
    listen("customerForwardForm", "submit", forwardCustomerMessage);
    listen("guestRequestForm", "submit", createGuestRequest);
    listen("housekeepingForm", "submit", createHousekeepingTask);
    listen("maintenanceForm", "submit", createMaintenanceRequest);
    listen("handoverForm", "submit", createShiftHandover);
    listen("printInvoice", "click", function () {
      document.body.classList.add("invoice-printing");
      window.print();
      window.setTimeout(function () { document.body.classList.remove("invoice-printing"); }, 500);
    });
    document.addEventListener("submit", function (event) {
      if (event.target.id === "assignBookingRoomForm") {
        event.preventDefault();
        assignRoom(event.target);
      } else if (event.target.id === "editCustomerForm") {
        saveCustomerEdit(event);
      }
    });

    listen("printReceipt", "click", function () {
      document.body.classList.add("receipt-printing");
      window.print();
      window.setTimeout(function () {
        document.body.classList.remove("receipt-printing");
      }, 500);
    });

    listen("exitDemo", "click", function (event) {
      if (!window.confirm("This frontend demo does not sign you out of the existing PHP session. Return to the hotel's login page?")) {
        event.preventDefault();
      }
    });

    window.addEventListener("storage", function (event) {
      if (event.key !== STORAGE_KEY || !event.newValue) return;
      try {
        const sharedState = JSON.parse(event.newValue);
        if (!validState(sharedState)) {
          throw new Error("The shared receptionist data has an unsupported format.");
        }
        state = sharedState;
        ensureSharedCollections();
        renderAll();
      } catch (error) {
        console.error("Could not refresh shared receptionist data:", error);
        showStorageNotice("Shared demo data changed in another tab but could not be read.");
      }
    });
  }

  function initialize() {
    loadState();
    ensureSharedCollections();
    installAdditionalSidebarLinks();
    if (storageAvailable) {
      syncRoomStatuses();
      persistState(false);
    }

    const checkInInput = document.getElementById("newBookingCheckIn");
    const checkOutInput = document.getElementById("newBookingCheckOut");
    const paymentDateInput = document.getElementById("paymentDate");
    const reportDateInput = document.getElementById("reportDate");
    const maintenanceDateInput = document.getElementById("maintenanceDate");
    if (checkInInput) {
      checkInInput.value = today;
    }
    if (checkOutInput) {
      checkOutInput.value = dateOffset(1);
    }
    if (paymentDateInput) {
      paymentDateInput.value = today;
    }
    if (reportDateInput) {
      reportDateInput.value = today;
    }
    if (maintenanceDateInput) {
      maintenanceDateInput.value = today;
    }
    const calendarDateInput = document.getElementById("calendarDate");
    const handoverDateInput = document.getElementById("handoverDate");
    if (calendarDateInput && !calendarDateInput.value) calendarDateInput.value = today;
    if (handoverDateInput && !handoverDateInput.value) handoverDateInput.value = today;
    const parameters = new URLSearchParams(window.location.search);
    if (document.body.dataset.page === "customer-messages" && parameters.has("customerId")) {
      selectedCustomerId = Number(parameters.get("customerId"));
    }
    bindEvents();
    renderAll();
    setActivePage();
    if (document.body.dataset.page === "payments" && parameters.has("bookingId")) {
      const paymentBooking = document.getElementById("paymentBooking");
      paymentBooking.value = parameters.get("bookingId");
      updatePaymentBalance();
      document.getElementById("paymentAmount").focus();
    } else if (document.body.dataset.page === "bookings" && parameters.has("bookingId")) {
      showBookingDetails(parameters.get("bookingId"));
    } else if (document.body.dataset.page === "rooms" && parameters.has("roomId")) {
      showRoomDetails(parameters.get("roomId"));
    }
  }

  initialize();
})();
