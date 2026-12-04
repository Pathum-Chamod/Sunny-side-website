# SEYLORI — Private Sri Lanka Tours

Interactive frontend prototype for **SEYLORI — Private Sri Lanka Tours** (`index.html`).

## Included Pages & Features

- **Public Pages (Single-File SPA)**: Home, Our Journeys, 10-Day Private Sri Lanka Explorer Tour Detail, Pricing & Packages, Request to Book / Customise Your Trip, Why Seylori, About Us (Sunny's Garden Hotel, Akurala), Book a Free Consultation (auto-detected timezone + Sri Lanka IST + `.ics` calendar download), Contact, and Legal (Terms, Privacy, Operator Identity).
- **Market & Currency Switcher**: Persists `AU · AUD`, `UK · GBP`, and `EU · EUR` selections across views (`localStorage`), displaying provisional AUD tiers (`2`, `4`, `5`, `6` travellers) and quote-only flows for UK/EU and custom groups (`1`, `3`, `7+`).
- **Owner Admin Portal** (linked in the footer):
  - Role switcher between **Adeesha Haljothi (Owner)** and **Local Staff (Operations)**
  - 10-status Booking & Enquiry Pipeline + audit log
  - Itemised Quote Builder (with 45-day full-payment vs. 25% deposit calculation)
  - Live AUD pricing & market publish controls
  - Tour CMS editor and Phase 2 Payment Gate checklist (online payments disabled for Phase 1)

## Preview Locally

Open `index.html` directly in Chrome, Edge, or Safari, or serve the folder locally:

```bash
python3 -m http.server 8000
```

Then visit `http://localhost:8000`.
