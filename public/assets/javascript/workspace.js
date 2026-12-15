"use strict";
const model = {
  index: new Map(),
  layout: { seats: [], floors: [], areas: [], elements: [] },
  state: null,
  floor: "",
  area: "",
  search: "",
  filter: "",
  live: false,
  version: null,
  edit: false,
  mapView: "map",
  positions: new Map(),
};
const workspace = $("#workspace"),
  dialog = $("#dialog");
const student = document.body.dataset.role === "student";
const can = (p) => document.body.dataset.permissions.split(",").includes(p);
const pretty = (s) =>
  String(s ?? "")
    .replaceAll("_", " ")
    .replace(/^./, (c) => c.toUpperCase());
const pill = (s) => '<span class="pill ' + esc(s) + '">' + esc(pretty(s)) + "</span>";
const button = (text, act, cls = "secondary", id = "", write = true) =>
  '<button type="button" class="' +
  cls +
  '" data-act="' +
  esc(act) +
  '" data-id="' +
  esc(id) +
  '" ' +
  (write ? "data-write" : "") +
  ">" +
  esc(text) +
  "</button>";
const link = (text, route, icon = "", cls = "secondary") =>
  '<a class="' + cls + '" href="' + esc(url(route)) + '">' + (icon ? ico(icon) : "") + esc(text) + "</a>";
const panel = (title, body, aside = "") =>
  '<section class="panel"><div class="card-head"><h2>' +
  esc(title) +
  "</h2>" +
  aside +
  '</div><div class="pad">' +
  body +
  "</div></section>";
const valTime = (t) => new Date(t.replace(" ", "T") + "Z").getTime();
function writeState() {
  for (const el of $$("[data-write]")) el.disabled = !model.live || el.dataset.busy === "true";
}
function paint(el, html) {
  if (!el || el._render === html) return;
  el.innerHTML = html;
  el._render = html;
  icons();
  writeState();
}
function message(text, ok = false) {
  feedback($("#banner"), text, ok);
}
function showDialog(title, html) {
  $("#dialog-title").textContent = title;
  $("#dialog-content").innerHTML = html;
  icons();
  writeState();
  if (!dialog.open) dialog.showModal();
  $("#dialog-content").querySelector("input, textarea, select, button, a")?.focus({ preventScroll: true });
}
function fieldHtml(f, values = {}) {
  const [name, label, type = "text", options = null, optional = false, inputAttributes = {}] = f;
  const value = values[name] ?? "";
  const attrs = ' name="' + esc(name) + '" ' + (optional ? "" : "required") + " ";
  let input;
  if (Array.isArray(options))
    input =
      "<select" +
      attrs +
      ">" +
      options
        .map((opt) => {
          const [v, l] = Array.isArray(opt) ? opt : [opt, pretty(opt)];
          return (
            '<option value="' +
            esc(v) +
            '" ' +
            (String(v) === String(value) ? "selected" : "") +
            ">" +
            esc(l) +
            "</option>"
          );
        })
        .join("") +
      "</select>";
  else if (type === "textarea")
    input = "<textarea" + attrs + ' maxlength="500">' + esc(value) + "</textarea>";
  else
    input =
      "<input" +
      attrs +
      ' type="' +
      esc(type) +
      '" value="' +
      esc(value) +
      '" ' +
      (type === "number" ? 'step="any"' : "") +
      " " +
      (type === "password" ? 'autocomplete="new-password"' : "") +
      Object.entries(inputAttributes)
        .map(([key, value]) => " " + key + '="' + esc(value) + '"')
        .join("") +
      ">";
  return "<label>" + esc(label) + input + "</label>";
}
function editForm(title, action, fields, values = {}, fixed = {}, submit = "Save changes", description = "") {
  showDialog(
    title,
    (description ? '<p class="muted notice">' + esc(description) + "</p>" : "") +
      '<form class="form-stack" id="edit-form">' +
      fields.map((f) => fieldHtml(f, values)).join("") +
      '<div class="form-feedback" hidden role="alert"></div><button type="submit" class="primary" data-write>' +
      esc(submit) +
      "</button></form>",
  );
  $("#edit-form").onsubmit = async (ev) => {
    ev.preventDefault();
    const form = ev.currentTarget;
    await mutate(action, { ...Object.fromEntries(new FormData(form)), ...fixed }, form);
  };
}
const reason = ["reason", "Reason", "textarea"];
let refreshing = false,
  pollAgain = false,
  pollTimer,
  failures = 0;
async function mutate(action, data, form = null) {
  if (!model.live) {
    message("Reconnect before making changes.");
    return false;
  }
  const submit = form?.querySelector('[type="submit"]');
  if (submit) {
    submit.dataset.busy = "true";
    submit.disabled = true;
  }
  try {
    const result = await api(action, data);
    if (dialog.open) dialog.close();
    const confirmations = {
      reserve: "Seat reserved. Check in before your hold expires.",
      join: "Seat request added to the waiting list.",
    };
    message(result.message || confirmations[action] || "Changes saved.", true);
    await afterMutation(action);
    if (result.reset_code)
      showDialog(
        "One-time password setup",
        '<p class="muted">Give this code privately to the verified account holder. It expires in 20 minutes.</p><code class="token">' +
          esc(result.reset_code) +
          "</code>",
      );
    await poll();
    return true;
  } catch (e) {
    if (form && form.isConnected) feedback($(".form-feedback", form), e.message);
    else message(e.message);
    if (!e.status || e.status >= 500) disconnected();
    return false;
  } finally {
    if (submit) {
      delete submit.dataset.busy;
      submit.disabled = !model.live;
    }
  }
}
function confirmAction(title, action, id, text, extra = {}, reasonNeeded = false) {
  editForm(title, action, reasonNeeded ? [reason] : [], {}, { id, ...extra }, title, text);
}
function disconnected() {
  model.live = false;
  const c = $("#connection");
  c.className = "connection offline";
  c.textContent = "Disconnected";
  c.hidden = false;
  c.title = model.state
    ? "Last successful update " + dateTime(model.state.updated)
    : "No successful update yet";
  if (!model.state) updateNotifications(null);
  writeState();
  const stamp = $("#updated");
  if (stamp)
    stamp.textContent = model.state
      ? "Last connected " + dateTime(model.state.updated)
      : "Waiting for a connection";
}
function updateNotifications(state) {
  const toggle = $("#notification-toggle"),
    badge = $("#badge"),
    markAll = $("#notification-read-all");
  const unread = state?.unread ?? 0;
  badge.textContent = unread;
  badge.hidden = !unread;
  toggle.setAttribute("aria-label", unread ? "Notifications, " + unread + " unread" : "Notifications");
  if (!unread && document.activeElement === markAll) toggle.focus();
  markAll.hidden = !unread;
  const notices = state?.notices ?? [];
  paint(
    $("#notification-items"),
    notices.length
      ? '<ul class="notification-list">' +
          notices
            .map(
              (note) =>
                (note.read_at
                  ? "<li>"
                  : '<li class="notification-unread"><span class="sr-only">Unread</span>') +
                "<strong>" +
                esc(note.title) +
                "</strong><p>" +
                esc(note.message) +
                '</p><time datetime="' +
                esc(note.created_at.replace(" ", "T") + "Z") +
                '">' +
                esc(dateTime(note.created_at)) +
                "</time></li>",
            )
            .join("") +
          "</ul>"
      : '<p class="empty">' +
          (state ? "No notifications yet." : "Notifications are unavailable right now.") +
          "</p>",
  );
}
function setupNotificationMenu() {
  const toggle = $("#notification-toggle"),
    panel = $("#notification-panel"),
    menu = toggle.parentElement;
  function setOpen(open) {
    toggle.setAttribute("aria-expanded", String(open));
    panel.hidden = !open;
  }
  toggle.addEventListener("click", () => setOpen(panel.hidden));
  document.addEventListener("click", (event) => {
    if (!panel.hidden && !menu.contains(event.target)) setOpen(false);
  });
  menu.addEventListener("focusout", (event) => {
    if (event.relatedTarget && !menu.contains(event.relatedTarget)) setOpen(false);
  });
  menu.addEventListener("keydown", (event) => {
    if (event.key !== "Escape" || panel.hidden) return;
    event.preventDefault();
    toggle.focus();
    setOpen(false);
  });
}
async function getLayout() {
  model.layout = await api("layout");
  model.index = new Map(model.layout.seats.map((s) => [Number(s.id), s]));
  if (!model.layout.floors.some((f) => f.id == model.floor))
    model.floor = String(model.layout.floors[0]?.id ?? "");
}
async function poll() {
  clearTimeout(pollTimer);
  if (refreshing) {
    pollAgain = true;
    return;
  }
  refreshing = true;
  try {
    const s = await api("status");
    if (["dashboard", "map", "inventory"].includes(PAGE) && model.version !== s.layout_version) {
      await getLayout();
      model.version = s.layout_version;
      if ($("#map-panel") && !model.edit) {
        mountMap();
        if (PAGE === "inventory") renderEditorTools();
      }
    }
    const reconnect = !model.live;
    if (reconnect && failures && $("#banner").classList.contains("error"))
      message("Connection restored. Seat availability is up to date.", true);
    model.state = s;
    model.live = true;
    failures = 0;
    const c = $("#connection");
    c.className = "connection live";
    c.hidden = true;
    c.textContent = "";
    updateNotifications(s);
    if (["map", "dashboard", "inventory"].includes(PAGE)) applySeats(s);
    if (student && $("#booking-info")) updateBookingInfo(s);
    if (PAGE === "dashboard") updateDashboard(s);
    if (PAGE === "scan") updateScannerCard(s);
    c.title = "Last successful update " + dateTime(s.updated);
    if (typeof syncRecordNotifications === "function") syncRecordNotifications(s);
    if (reconnect) writeState();
  } catch (e) {
    failures++;
    disconnected();
    if (failures === 1) message(e.message);
  } finally {
    refreshing = false;
    const delay = pollAgain
      ? 0
      : document.hidden
        ? 30000
        : failures
          ? Math.min(30000, 3000 * 2 ** Math.min(failures, 4))
          : 3000;
    pollAgain = false;
    pollTimer = setTimeout(poll, delay);
  }
}
document.addEventListener("visibilitychange", () => {
  if (!document.hidden) poll();
});
window.addEventListener("online", poll);
window.addEventListener("offline", disconnected);
window.addEventListener("pageshow", (e) => {
  if (e.persisted) poll();
});
const stateIcons = { available: "check", occupied: "user-round", reserved: "clock-3", unavailable: "minus" };
function mapPanel(editor = false) {
  return (
    '<section class="panel" id="map-panel" aria-labelledby="floor-plan-title"><header class="card-head">' +
    (PAGE === "map"
      ? '<h2 class="sr-only" id="floor-plan-title">Floor plan</h2>'
      : '<h2 id="floor-plan-title">Floor plan</h2>') +
    '<div class="map-options"><div id="floor-choice"></div><button type="button" class="secondary small" id="map-mode" hidden></button></div></header>' +
    (student && PAGE === "map" ? '<p class="booking-info" id="booking-info"></p>' : "") +
    '<div class="toolbar" id="map-filters" hidden></div><div class="map-scroll" id="map-canvas"></div>' +
    '<div class="legend-foot"><div class="legend" aria-label="Seat status legend">' +
    Object.keys(stateIcons)
      .map((status) => '<span><i class="status-dot ' + status + '"></i>' + pretty(status) + "</span>")
      .join("") +
    '</div><small id="updated" class="subtle"></small></div>' +
    (editor ? '<div id="editor-tools" class="controls editor-tools" hidden></div>' : "") +
    "</section>"
  );
}
function opts(list, key = "name") {
  return list.map((x) => '<option value="' + esc(x.id) + '">' + esc(x[key]) + "</option>").join("");
}
function mountMap() {
  const floor = $("#floor-choice");
  if (!floor) return;
  const filters = $("#map-filters");
  const canvas = $("#map-canvas");
  const mode = $("#map-mode");
  const seats = model.layout.seats.filter((s) => s.floor_id == model.floor);
  const elements = model.layout.elements.filter((element) => element.floor_id == model.floor);
  const legend = $(".legend");
  floor.hidden = !model.floor;
  filters.hidden = !seats.length || model.edit;
  mode.hidden = !seats.length || model.edit || PAGE === "inventory";
  legend.hidden = !seats.length;
  if (!model.floor) {
    if (model.version === null && PAGE !== "inventory") {
      canvas.innerHTML = '<p class="map-empty">Loading floor plan…</p>';
      return;
    }
    canvas.innerHTML =
      '<div class="map-empty"><strong>No floors yet</strong>' +
      (PAGE === "inventory"
        ? "Add a floor in the Floors tab to begin."
        : can("inventory")
          ? "Set up your library to show seat availability.<div>" +
            link("Set up library", "inventory") +
            "</div>"
          : "Your library’s floor plan will appear here when it is ready.") +
      "</div>";
    return;
  }
  floor.innerHTML =
    '<label><span class="sr-only">Floor</span><select id="floor">' +
    opts(model.layout.floors) +
    "</select></label>";
  $("#floor").value = model.floor;
  $("#floor").onchange = (e) => {
    model.floor = e.target.value;
    model.area = "";
    mountMap();
    $("#floor").focus();
    if (PAGE === "inventory") renderEditorTools();
  };
  if (!seats.length && !elements.length) {
    canvas.innerHTML =
      '<div class="map-empty"><strong>No seats on this floor</strong>' +
      (can("inventory")
        ? "Create an area and add seats to populate the floor plan."
        : "Choose another floor to browse seats.") +
      "</div>";
    return;
  }
  filters.innerHTML =
    '<input type="search" id="seat-search" aria-label="Search seats or facilities" placeholder="Find a seat">' +
    '<select id="area" aria-label="Library area"><option value="">All areas</option>' +
    opts(model.layout.areas.filter((a) => a.floor_id == model.floor)) +
    '</select><select id="seat-state" aria-label="Seat status"><option value="">All statuses</option>' +
    Object.keys(stateIcons)
      .map((status) => '<option value="' + status + '">' + pretty(status) + "</option>")
      .join("") +
    "</select>";
  for (const [selector, key] of [
    ["#seat-search", "search"],
    ["#area", "area"],
    ["#seat-state", "filter"],
  ]) {
    const input = $(selector);
    input.value = model[key];
    input.oninput = () => {
      model[key] = input.value;
      filterMap();
    };
  }
  function changeView() {
    const list = !model.edit && PAGE !== "inventory" && model.mapView === "list";
    $("#floor-map").hidden = list;
    $("#seat-list").hidden = !list;
    mode.textContent = list ? "Map view" : "List view";
    filterMap();
  }
  mode.onclick = () => {
    model.mapView = model.mapView === "map" ? "list" : "map";
    changeView();
  };
  const pos = (item) => "left:" + Number(item.position_x) + "%;top:" + Number(item.position_y) + "%";
  const landmarkIcons = {
    entrance: "door-open",
    exit: "log-out",
    desk: "library",
    table: "table-2",
    label: "map-pin",
  };
  canvas.innerHTML =
    '<div class="map" id="floor-map" aria-label="Library floor plan"><div class="map-plot">' +
    elements
      .map(
        (item) =>
          '<span class="landmark" data-kind="element" data-item="' +
          item.id +
          '" style="' +
          pos(item) +
          '" title="' +
          esc(item.label) +
          '">' +
          ico(landmarkIcons[item.kind]) +
          "<span>" +
          esc(item.label) +
          "</span></span>",
      )
      .join("") +
    seats
      .map(
        (seat) =>
          '<button type="button" class="map-seat" data-kind="seat" id="map-seat-' +
          seat.id +
          '" data-item="' +
          seat.id +
          '" style="' +
          pos(seat) +
          ";rotate:" +
          Number(seat.rotation) +
          'deg"></button>',
      )
      .join("") +
    '</div></div><div id="seat-list" class="seat-list" hidden></div><p class="hint" id="map-empty" hidden></p>';
  for (const s of seats) paintSeat(s.id, s.status);
  if (model.state) applySeats(model.state);
  changeView();
  icons();
  if (model.edit) bindEditor();
}
function paintSeat(id, status) {
  const el = document.getElementById("map-seat-" + Number(id));
  if (!el || el.dataset.status === status) return;
  const seat = model.index.get(Number(id));
  if (!seat) return;
  el.dataset.status = status;
  el.className = "map-seat " + status;
  el.innerHTML = ico(stateIcons[status]) + "<span>" + esc(seat.seat_code) + "</span>";
  el.setAttribute("aria-label", seat.seat_code + ", " + status);
  el.title = seat.seat_code + " · " + pretty(status);
}
function filterMap() {
  const visible = [];
  const query = model.search.trim().toLowerCase();
  const nodes = $$(".map-seat", $("#map-canvas"));
  for (const el of nodes) {
    const seat = model.index.get(Number(el.dataset.item));
    const status = el.dataset.status;
    const matches =
      model.edit ||
      ((!model.area || seat.area_id == model.area) &&
        (!model.filter || status === model.filter) &&
        [seat.seat_code, seat.seat_type, seat.area, seat.facilities].join(" ").toLowerCase().includes(query));
    el.hidden = !matches;
    if (matches) visible.push({ seat, status });
  }
  const result = $("#map-empty");
  if (result) {
    result.textContent = nodes.length ? "No seats match these filters." : "No seats on this floor.";
    result.hidden = visible.length > 0 || model.edit;
  }
  const list = $("#seat-list");
  if (list && !list.hidden) {
    const focused = list.contains(document.activeElement) ? document.activeElement.dataset.seat : null;
    paint(
      list,
      visible
        .map(
          ({ seat, status }) =>
            '<button type="button" class="seat-result" data-seat="' +
            seat.id +
            '"><strong>' +
            esc(seat.seat_code) +
            "</strong><span>" +
            esc(seat.area) +
            "</span>" +
            pill(status) +
            "</button>",
        )
        .join(""),
    );
    if (focused)
      (list.querySelector('[data-seat="' + focused + '"]') || $("#map-mode")).focus({ preventScroll: true });
  }
}
function applySeats(state) {
  let change = false;
  for (const s of state.seats) {
    const el = document.getElementById("map-seat-" + s.id);
    if (el && el.dataset.status !== s.status) {
      paintSeat(s.id, s.status);
      change = true;
    }
  }
  if (change) {
    icons();
    filterMap();
  }
  if ($("#updated"))
    $("#updated").textContent =
      "Updated " + new Date(state.updated).toLocaleTimeString(undefined, { timeZone: TZ });
}
function kv(label, value) {
  return '<div class="kv"><span>' + esc(label) + "</span><strong>" + esc(value) + "</strong></div>";
}
function bookingActions() {
  return (
    '<div class="controls">' +
    button("Reserve a seat", "quick-reserve", "primary") +
    button("Request a seat", "request-seat") +
    "</div>"
  );
}
function bookingConflict(state) {
  if (!state) return "Wait for seat availability to load.";
  if (state.session) return "Check out of your current session before booking another seat.";
  if (state.reservation) return "You already have a hold on seat " + state.reservation.seat_code + ".";
  return "";
}
function closedForBooking(hours) {
  const schedule = hours.hours === "Closed today" ? "" : " Today's hours are " + hours.hours + ".";
  return "The library is closed. You can reserve or request a seat during library hours." + schedule;
}
function updateBookingInfo(state) {
  const info = $("#booking-info");
  let text;
  if (state.reservation) {
    text =
      "Seat " +
      state.reservation.seat_code +
      " is held for you until " +
      dateTime(state.reservation.expires_at) +
      ".";
  } else if (!(state.counts.available || state.counts.occupied || state.counts.reserved)) {
    text = "There are no reservable seats in the library yet.";
  } else if (!state.hours.open) {
    text = closedForBooking(state.hours);
  } else if (state.counts.available) {
    text = "Choose an available seat to reserve it. Check in when you arrive using the seat label.";
  } else {
    text = state.booking.queue_enabled
      ? "No seats are available right now. Use Request a seat to join the waiting list."
      : "No seats are available right now.";
  }
  if (info.textContent !== text) info.textContent = text;
}
function bookingOptions(state) {
  const usable = new Set(),
    areasWithFreeSeats = new Set(),
    available = [];
  for (const { id, status } of state.seats) {
    const seat = model.index.get(Number(id));
    if (!seat || status === "unavailable") continue;
    usable.add(seat.area_id);
    if (status === "available") {
      available.push([seat.id, seat.seat_code + " · " + seat.floor + " / " + seat.area]);
      areasWithFreeSeats.add(seat.area_id);
    }
  }
  const areas = model.layout.areas.filter((area) => usable.has(area.id) && !areasWithFreeSeats.has(area.id));
  return { available, areas, anyArea: usable.size > 0 && !available.length };
}
function bookingMessage(title, text) {
  showDialog(title, '<p class="muted">' + esc(text) + "</p>");
}
function quickReserve() {
  const state = model.state;
  const title = "Reserve a seat";
  const conflict = bookingConflict(state);
  if (conflict) return bookingMessage(title, conflict);
  if (!state.hours.open) return bookingMessage(title, closedForBooking(state.hours));
  const { available } = bookingOptions(state);
  if (!available.length) {
    showDialog(
      title,
      '<p class="muted">No seats are available right now.</p>' +
        (state.booking.queue_enabled
          ? '<div class="controls notice">' + button("Request a seat", "request-seat") + "</div>"
          : ""),
    );
    return;
  }
  editForm(
    title,
    "reserve",
    [["seat_id", "Available seat", "select", [["", "Choose a seat"], ...available]]],
    {},
    {},
    "Reserve seat",
    "Your seat will be held for " +
      state.booking.hold_minutes +
      " minutes. Check in from the seat label when you arrive.",
  );
}
function requestSeat(preferredArea) {
  const state = model.state;
  const title = "Request a seat";
  const conflict = bookingConflict(state);
  if (conflict) return bookingMessage(title, conflict);
  if (!state.hours.open) return bookingMessage(title, closedForBooking(state.hours));
  if (state.queue)
    return bookingMessage(title, "You are already on the waiting list. View your request on the overview.");
  if (!state.booking.queue_enabled) return bookingMessage(title, "The waiting list is currently closed.");
  const { available, areas, anyArea } = bookingOptions(state);
  if (!areas.length) {
    return bookingMessage(
      title,
      available.length
        ? "A seat is available now. Use Reserve a seat to book it."
        : "There are no reservable seats in the library yet.",
    );
  }
  const floorNames = new Map(model.layout.floors.map((floor) => [floor.id, floor.name]));
  const options = [
    ["", anyArea ? "Any area" : "Choose an area"],
    ...areas.map((area) => [area.id, area.name + " · " + floorNames.get(area.floor_id)]),
  ];
  editForm(
    title,
    "join",
    [["area_id", "Preferred area", "select", options, anyArea]],
    { area_id: areas.some((area) => area.id == preferredArea) ? preferredArea : "" },
    {},
    "Join waiting list",
    "We’ll notify you here when a seat is offered.",
  );
}
async function seatDetail(id) {
  try {
    const s = await api("seat", null, { id });
    let html =
      kv("Location", s.floor + " / " + s.area) +
      kv("Seat type", s.seat_type) +
      kv("Facilities", s.facilities || "None listed") +
      kv("Recorded status", pretty(s.status));
    const st = model.state;
    if (student) {
      let note = bookingConflict(st);
      if (!note && s.status === "unavailable") note = "This seat is unavailable for reservations.";
      if (!note && !st.hours.open) note = closedForBooking(st.hours);
      if (!note && s.status !== "available") note = "This seat is currently " + s.status + ".";
      if (note) html += '<p class="muted notice">' + esc(note) + "</p>";
      else
        html += '<div class="controls notice">' + button("Reserve seat", "reserve", "primary", id) + "</div>";
      if (
        !bookingConflict(st) &&
        st.hours.open &&
        st.booking.queue_enabled &&
        !st.queue &&
        s.status !== "unavailable" &&
        s.status !== "available" &&
        bookingOptions(st).areas.some((area) => area.id == s.area_id)
      ) {
        html +=
          '<div class="controls notice">' +
          button("Request a seat", "request-seat", "secondary", s.area_id) +
          "</div>";
      }
    }
    if (can("operations") && ["available", "unavailable"].includes(s.status))
      html +=
        '<div class="controls notice">' +
        button(
          s.status === "available" ? "Block seat" : "Restore seat",
          s.status === "available" ? "block" : "restore",
          "secondary",
          id,
        ) +
        "</div>";
    if (can("inventory"))
      html +=
        '<p class="notice"><a href="' + esc(url("api/qr", { id })) + '">Print or download seat QR</a></p>';
    showDialog("Seat " + s.seat_code, html);
  } catch (e) {
    message(e.message);
  }
}
const dashboardCounts = ["available", "occupied", "reserved", "unavailable"];
function dashboard() {
  const operations = can("operations");
  const countLinks = { occupied: url("sessions", { task: "active" }) };
  const metrics = dashboardCounts
    .slice(1)
    .map((key) => {
      const tag = operations && countLinks[key] ? "a" : "div";
      const href = tag === "a" ? ' href="' + esc(countLinks[key]) + '"' : "";
      return (
        "<" +
        tag +
        ' class="dashboard-metric"' +
        href +
        '><span><i class="status-dot ' +
        key +
        '"></i>' +
        pretty(key) +
        '</span><strong id="n-' +
        key +
        '">—</strong></' +
        tag +
        ">"
      );
    })
    .join("");
  const availability =
    '<section class="panel dashboard-availability" aria-label="Seat availability">' +
    '<div class="dashboard-capacity"><div><h2>Available seats</h2><p class="dashboard-count"><strong id="n-available">—</strong>' +
    '<span>of <b id="n-total">—</b> total seats</span></p></div>' +
    (student
      ? '<div class="dashboard-seat-icon" aria-hidden="true">' + ico("armchair") + "</div>"
      : '<p class="dashboard-occupancy"><strong id="occupancy-rate">—</strong><span>Occupied</span></p>') +
    "</div>" +
    '<div class="seat-meter" aria-hidden="true">' +
    dashboardCounts.map((key) => '<span class="' + key + '" id="meter-' + key + '"></span>').join("") +
    "</div>" +
    '<div class="dashboard-metrics">' +
    metrics +
    "</div>" +
    (student ? '<div id="dashboard-booking">' + bookingActions() + "</div>" : "") +
    "</section>";
  const side = student
    ? '<div id="current-card"></div>'
    : operations
      ? '<div id="operations-card"></div>'
      : "";
  workspace.innerHTML =
    '<div class="dashboard-grid' +
    (side ? "" : " dashboard-grid-wide") +
    '">' +
    availability +
    side +
    '<div class="dashboard-map">' +
    mapPanel() +
    "</div>" +
    (operations && !student ? '<div id="activity-card"></div>' : "") +
    "</div>";
  mountMap();
}
function updateDashboard(s) {
  const total = Object.values(s.counts).reduce((a, b) => a + b, 0);
  for (const [key, value] of Object.entries({ total, ...s.counts })) {
    $("#n-" + key).textContent = value;
  }
  const occupancy = $("#occupancy-rate");
  if (occupancy) occupancy.textContent = (total ? Math.round((s.counts.occupied * 100) / total) : 0) + "%";
  const openStatus = $("#open-status");
  openStatus.textContent = s.hours.open ? "Library open" : "Library closed";
  openStatus.dataset.open = String(s.hours.open);
  $("#operating").textContent = s.hours.hours === "Closed today" ? "" : s.hours.hours;
  for (const [status, count] of Object.entries(s.counts)) {
    $("#meter-" + status).style.width = (total ? (count / total) * 100 : 0) + "%";
  }
  if (student) {
    const t = s.session,
      r = s.reservation,
      q = s.queue;
    $("#dashboard-booking").hidden = Boolean(t || r);
    let title = "My seat";
    let body;
    if (t) {
      title = "Current session";
      body =
        '<p class="visit-seat">Seat ' +
        esc(t.seat_code) +
        "</p>" +
        kv("Expected end", dateTime(t.expected_end_at)) +
        '<p class="visit-countdown" data-countdown="' +
        esc(t.expected_end_at) +
        '"></p>' +
        '<div class="controls notice">' +
        button("Check out", "checkout", "primary", t.id) +
        (!t.extension_requested
          ? button("Request extension", "request-extension", "secondary", t.id)
          : pill("Extension pending")) +
        "</div>";
    } else if (r) {
      title = q?.status === "offered" ? "Seat offer" : "Current reservation";
      body =
        '<p class="visit-seat">Seat ' +
        esc(r.seat_code) +
        "</p>" +
        kv("Check in by", dateTime(r.expires_at)) +
        '<div class="controls notice">' +
        link("Scan label", "scan", "scan-line") +
        button("Cancel hold", "cancel", "plain", r.id) +
        "</div>";
    } else if (q?.status === "waiting") {
      title = "Waiting list";
      body =
        '<div class="visit-queue"><strong>' +
        esc(q.queue_position) +
        "</strong><span>Queue position</span></div>" +
        kv("Preferred area", q.area) +
        '<div class="controls notice">' +
        button("Leave waiting list", "leave", "secondary", q.id) +
        "</div>";
    } else {
      body =
        '<div class="visit-empty">' + ico("armchair") + "<p>No active reservation or seat session.</p></div>";
    }
    paint($("#current-card"), panel(title, body));
  } else if (s.operations) {
    const o = s.operations;
    const tasks = [
      ["Awaiting verification", o.pending, "sessions", { task: "verification" }, "clipboard-check"],
      ["Overdue sessions", o.review, "sessions", { status: "review" }, "clock-3"],
      ["Extension requests", o.extensions, "sessions", { task: "extension" }, "calendar-clock"],
      ["Waiting students", o.waiting, "queue", { task: "waiting" }, "list-ordered"],
    ];
    const taskLinks = tasks
      .map(
        ([label, count, route, params, icon]) =>
          '<a class="operational-link" href="' +
          esc(url(route, params)) +
          '"><span>' +
          ico(icon) +
          label +
          '</span><strong class="' +
          (Number(count) > 0 ? "needs-action" : "") +
          '">' +
          esc(count) +
          "</strong></a>",
      )
      .join("");
    paint(
      $("#operations-card"),
      '<section class="panel"><div class="card-head"><h2>Session desk</h2></div>' +
        '<div class="operational-list">' +
        taskLinks +
        "</div></section>",
    );
    paint(
      $("#activity-card"),
      panel(
        "Recent activity",
        s.activity
          .map(
            (x) =>
              '<div class="list-row"><strong>' +
              esc(x.action + " · " + x.seat_code) +
              "</strong><small>" +
              esc(dateTime(x.event_time)) +
              "</small></div>",
          )
          .join("") || '<p class="muted">No recorded visits yet.</p>',
      ),
    );
  }
  countdown();
}
function countdown() {
  for (const el of $$("[data-countdown]")) {
    const seconds = Math.ceil((valTime(el.dataset.countdown) - Date.now()) / 1000);
    el.textContent =
      seconds <= 0
        ? "Time elapsed · librarian review required"
        : Math.floor(seconds / 3600) +
          "h " +
          (Math.floor(seconds / 60) % 60) +
          "m " +
          (seconds % 60) +
          "s remaining";
  }
}
setInterval(countdown, 1000);
let scanner = null,
  startingCamera = false,
  scanBusy = false;
function scannerPage() {
  workspace.innerHTML =
    '<div class="split">' +
    panel(
      "Use camera",
      '<div id="reader" class="scan-area" hidden></div><p class="muted" id="scan-mode"></p><p id="camera-status" class="hint notice" role="status" hidden></p><div class="controls notice">' +
        button("Start camera", "camera", "primary") +
        button("Stop camera", "stop-camera", "secondary", "", false) +
        "</div>",
    ) +
    panel(
      "Use a printed code",
      '<form id="manual" class="form-stack"><label>Code printed below the QR<input id="token" name="token" autocomplete="off" spellcheck="false" required></label><button class="secondary" data-write>Look up seat</button></form>',
    ) +
    "</div>";
  $('[data-act="stop-camera"]').hidden = true;
  $("#manual").onsubmit = (e) => {
    e.preventDefault();
    lookup($("#token").value);
  };
}
function updateScannerCard(s) {
  const el = $("#scan-mode");
  if (el)
    el.textContent = s.session ? "Scan your assigned seat to check out." : "Scan a seat label to check in.";
}
async function stopCamera() {
  if (scanner?.isScanning) {
    await scanner.stop();
  }
  if (scanner) {
    scanner.clear();
    scanner = null;
  }
  showCamera(false);
  $("#camera-status").hidden = true;
}
function showCamera(running) {
  $("#reader").hidden = !running;
  $('[data-act="camera"]').hidden = running;
  $('[data-act="stop-camera"]').hidden = !running;
}
async function lookup(raw) {
  if (scanBusy) return;
  scanBusy = true;
  try {
    await stopCamera();
    const token = String(raw)
      .trim()
      .replace(/^seatsync:/, "");
    const s = await api("qr-validate", { token });
    const current = await api("status");
    model.state = current;
    const t = current.session,
      r = current.reservation;
    if (t && t.seat_id != s.id) throw new Error("Scan your assigned seat to check out.");
    const action = t ? "checkout" : "checkin";
    const fixed = { token };
    if (t) fixed.id = t.id;
    if (r) fixed.reservation_id = r.id;
    editForm(
      t ? "Check out" : "Check in",
      action,
      [],
      {},
      fixed,
      t ? "Confirm check-out" : "Confirm check-in",
      "Seat " + s.seat_code + " · " + s.floor + " / " + s.area + " · " + pretty(s.status),
    );
  } catch (e) {
    message(e.message);
  } finally {
    scanBusy = false;
  }
}
async function startCamera() {
  if (startingCamera || scanner?.isScanning) return;
  startingCamera = true;
  const start = $('[data-act="camera"]');
  start.dataset.busy = "true";
  writeState();
  const status = $("#camera-status");
  status.hidden = false;
  status.textContent = "Waiting for camera permission…";
  try {
    if (!window.isSecureContext || !navigator.mediaDevices)
      throw new Error("Camera access requires HTTPS or localhost. Enter the printed seat code below.");
    $("#reader").hidden = false;
    scanner = new Html5Qrcode("reader");
    await scanner.start({ facingMode: "environment" }, { fps: 8, qrbox: 200 }, lookup, () => {});
    showCamera(true);
    status.textContent = "Center the seat label in the frame.";
  } catch (e) {
    if (scanner && !scanner.isScanning) {
      scanner.clear();
      scanner = null;
    }
    showCamera(false);
    status.textContent = "Camera unavailable. Check your browser permissions or enter the printed code.";
  } finally {
    delete start.dataset.busy;
    writeState();
    startingCamera = false;
  }
}
document.addEventListener("click", (e) => {
  const seat = e.target.closest(".map-seat, .seat-result");
  if (seat && !model.edit) {
    seatDetail(seat.dataset.item ?? seat.dataset.seat);
    return;
  }
  const el = e.target.closest("[data-act]");
  if (!el) return;
  const act = el.dataset.act,
    id = el.dataset.id;
  if (act === "reserve")
    confirmAction("Reserve seat", "reserve", id, "Hold this seat until the check-in deadline?", {
      seat_id: id,
    });
  if (act === "checkout") confirmAction("Check out", "checkout", id, "Confirm you have vacated this seat.");
  if (act === "request-extension")
    confirmAction("Request extension", act, id, "Send your extension request to library staff.");
  if (act === "cancel")
    confirmAction(
      "Cancel reservation",
      act,
      id,
      "Release this hold and process the waiting list?",
      {},
      !student,
    );
  if (act === "leave")
    confirmAction(
      "Leave waiting list",
      act,
      id,
      "Remove this queue entry and release any offer?",
      {},
      !student,
    );
  if (student && act === "quick-reserve") quickReserve();
  if (student && act === "request-seat") requestSeat(id);
  if (["block", "restore"].includes(act))
    confirmAction(
      pretty(act) + " seat",
      "block",
      id,
      "This changes the seat’s operational status.",
      { status: act === "block" ? "blocked" : "active" },
      true,
    );
  if (act === "camera") startCamera();
  if (act === "stop-camera") stopCamera().catch((err) => message(err.message));
});
async function afterMutation(action) {
  if (["seat", "floor", "area", "element", "layout", "block"].includes(action)) {
    await getLayout();
    if ($("#map-panel")) mountMap();
  }
  if (typeof reloadManagement === "function") await reloadManagement(action);
}
document.addEventListener("DOMContentLoaded", async () => {
  setupNotificationMenu();
  const media = matchMedia("(max-width:780px)");
  const menu = $("#menu"),
    scrim = $("#scrim"),
    sidebar = $("#sidebar"),
    content = $(".content-shell");
  function setMobileNav(open) {
    document.body.classList.toggle("menu-open", open);
    sidebar.inert = !open;
    content.inert = open;
    menu.setAttribute("aria-expanded", String(open));
    const focusTarget = open
      ? sidebar.querySelector(".nav-link[aria-current]") || sidebar.querySelector(".nav-link")
      : menu;
    focusTarget.focus({ preventScroll: true });
  }
  function syncNav() {
    const restoreFocus = media.matches && sidebar.contains(document.activeElement);
    document.body.classList.remove("menu-open");
    sidebar.inert = media.matches;
    content.inert = false;
    menu.setAttribute(
      "aria-expanded",
      String(!media.matches && !document.body.classList.contains("sidebar-small")),
    );
    if (restoreFocus) menu.focus({ preventScroll: true });
  }
  syncNav();
  media.addEventListener("change", syncNav);
  menu.onclick = () => {
    if (media.matches) setMobileNav(true);
    else menu.setAttribute("aria-expanded", String(!document.body.classList.toggle("sidebar-small")));
  };
  scrim.onclick = () => setMobileNav(false);
  $("#nav-close").onclick = scrim.onclick;
  document.addEventListener("keydown", (e) => {
    if (!document.body.classList.contains("menu-open")) return;
    if (e.key === "Escape") setMobileNav(false);
    if (e.key === "Tab") {
      const focusable = $$("a, button", sidebar).filter((el) => el.getClientRects().length);
      if (e.shiftKey && document.activeElement === focusable[0]) {
        e.preventDefault();
        focusable.at(-1).focus();
      } else if (!e.shiftKey && document.activeElement === focusable.at(-1)) {
        e.preventDefault();
        focusable[0].focus();
      }
    }
  });
  $("#logout").onclick = async () => {
    try {
      await api("logout", {});
      location.assign(url("login"));
    } catch (e) {
      message(e.message);
    }
  };
  try {
    if (PAGE === "dashboard") dashboard();
    else if (PAGE === "map") {
      if (student) $("#page-actions").innerHTML = bookingActions();
      workspace.innerHTML = mapPanel();
      mountMap();
    } else if (PAGE === "scan") scannerPage();
    else await managementPage();
  } catch (e) {
    message(e.message);
    workspace.innerHTML = '<button class="secondary" id="retry-load">Retry loading</button>';
    $("#retry-load").onclick = () => location.reload();
  }
  workspace.setAttribute("aria-busy", "false");
  icons();
  await poll();
});
