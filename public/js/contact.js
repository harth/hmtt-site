// Contact form: posts to /contact.php and shows the result inline.
const form = document.querySelector("#contact-form");
if (form) {
  const status = document.querySelector("#contact-status");
  const btn = form.querySelector("button[type=submit]");

  const say = (msg, isError) => {
    status.textContent = msg;
    status.dataset.state = isError ? "error" : "ok";
  };

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!form.reportValidity()) return;
    btn.disabled = true;
    say("Sending…", false);
    try {
      const res = await fetch("/contact.php", { method: "POST", body: new FormData(form) });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) {
        form.hidden = true;
        const thanks = document.querySelector("#contact-thanks");
        thanks.hidden = false;
        thanks.focus();
      } else {
        say(data.message || "Something went wrong. Please try again.", true);
      }
    } catch {
      say("Network error. Please try again.", true);
    } finally {
      btn.disabled = false;
      if (window.turnstile) window.turnstile.reset();
    }
  });
}
