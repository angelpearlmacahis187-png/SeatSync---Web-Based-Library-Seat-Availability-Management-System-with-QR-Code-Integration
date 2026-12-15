"use strict";
const BASE = document.querySelector('meta[name="app-base"]').content;
const TZ = document.querySelector('meta[name="timezone"]').content;
const PAGE = document.body.dataset.page;
const $ = (q, root = document) => root.querySelector(q);
const $$ = (q, root = document) => [...root.querySelectorAll(q)];
const esc = (value) =>
  String(value ?? "").replace(
    /[&<>"']/g,
    (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
  );
const url = (route, params = {}) => BASE + "/index.php?" + new URLSearchParams({ r: route, ...params });
const ico = (name) => '<i aria-hidden="true" data-lucide="' + esc(name) + '"></i>';
const icons = () => window.lucide?.createIcons();
const dateTime = (raw) =>
  raw
    ? new Date(raw.includes("T") ? raw : raw.replace(" ", "T") + "Z").toLocaleString(undefined, {
        timeZone: TZ,
        month: "short",
        day: "numeric",
        hour: "2-digit",
        minute: "2-digit",
      })
    : "—";
let lastInteraction = Date.now();
for (const event of ["keydown", "pointerdown"])
  document.addEventListener(
    event,
    () => {
      lastInteraction = Date.now();
    },
    { passive: true },
  );
async function api(route, data = null, params = {}) {
  const controller = new AbortController(),
    timer = setTimeout(() => controller.abort(), 12000);
  try {
    const headers = {
      Accept: "application/json",
      "X-User-Active": Date.now() - lastInteraction < 10000 ? "1" : "0",
    };
    const options = { credentials: "same-origin", cache: "no-store", headers, signal: controller.signal };
    if (data !== null) {
      options.method = "POST";
      headers["Content-Type"] = "application/json";
      headers["X-CSRF-Token"] = $('meta[name="csrf-token"]').content;
      options.body = JSON.stringify(data);
    }
    const response = await fetch(url("api/" + route, params), options);
    const body = await response
      .json()
      .catch(() => ({ error: "The server returned an unreadable response." }));
    if (!response.ok || !body.ok) {
      if (response.status === 401 && $("#workspace")) location.assign(url("login"));
      const error = new Error(body.error || "Request failed.");
      error.status = response.status;
      throw error;
    }
    return body.data;
  } catch (e) {
    if (e.name === "AbortError")
      throw new Error("The server timed out. Check your connection and try again.");
    if (e instanceof TypeError) throw new Error("Connection interrupted. Check your network and try again.");
    throw e;
  } finally {
    clearTimeout(timer);
  }
}
function feedback(el, message, success = false) {
  el.textContent = message;
  el.hidden = false;
  el.className = "form-feedback " + (success ? "success" : "error");
}
const isStudentId = (input) => input instanceof HTMLInputElement && input.name === "student_id";
const hasNonDigits = (text) => /[^0-9]/.test(text);

document.addEventListener("beforeinput", (event) => {
  if (isStudentId(event.target) && !event.isComposing && hasNonDigits(event.data ?? "")) {
    event.preventDefault();
  }
});
document.addEventListener("paste", (event) => {
  const input = event.target;
  if (!isStudentId(input) || !event.clipboardData) return;
  const text = event.clipboardData.getData("text");
  const selected = input.selectionEnd - input.selectionStart;
  if (hasNonDigits(text) || input.value.length - selected + text.length > input.maxLength) {
    event.preventDefault();
  }
});
function cleanStudentId(event) {
  const input = event.target;
  if (!isStudentId(input) || event.isComposing) return;
  const value = input.value.replace(/[^0-9]/g, "").slice(0, input.maxLength);
  if (value === input.value) return;
  const caret = input.value.slice(0, input.selectionStart).replace(/[^0-9]/g, "").length;
  input.value = value;
  input.setSelectionRange(caret, caret);
}
document.addEventListener("input", cleanStudentId);
document.addEventListener("compositionend", cleanStudentId);

document.addEventListener("click", (ev) => {
  const termsLink = ev.target.closest("[data-open-terms]");
  const termsDialog = termsLink && $("#signup-terms");
  if (termsDialog && typeof termsDialog.showModal === "function") {
    ev.preventDefault();
    termsDialog.showModal();
    return;
  }
  const toggle = ev.target.closest("[data-toggle-password]");
  if (!toggle) return;
  const input = toggle.parentElement.querySelector("input"),
    show = input.type === "password";
  input.type = show ? "text" : "password";
  toggle.setAttribute("aria-label", show ? "Hide password" : "Show password");
  toggle.innerHTML = ico(show ? "eye-off" : "eye");
  icons();
});
document.addEventListener("DOMContentLoaded", () => {
  icons();
  const form = $("#auth-form");
  if (!form) return;
  form.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    const btn = form.querySelector('[type="submit"]');
    btn.disabled = true;
    try {
      const result = await api(PAGE, Object.fromEntries(new FormData(form)));
      if (PAGE === "login") {
        location.assign(url("dashboard"));
        return;
      }
      feedback($(".form-feedback", form), result.message, true);
      form.reset();
    } catch (e) {
      feedback($(".form-feedback", form), e.message);
    } finally {
      btn.disabled = false;
    }
  });
});
