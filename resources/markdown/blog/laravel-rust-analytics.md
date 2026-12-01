---
title: "Analytics for Laravel for Rust: SimpleStats Supports It from Day One"
slug: "laravel-rust-analytics"
date: "2026-12-02"
excerpt: "Laravel for Rust just launched, and SimpleStats supports it from day one. The official client crate tracks visitors, registrations, logins, payments and page views right inside your Rust app, server-side and without a cookie banner. Install it in three steps and see which channel brings your paying customers."
tags:
  - Laravel
  - Rust
  - Server-Side Tracking
  - Integrations
  - Product Update
published: false
author_id: 1
---

Laravel just released [Laravel for Rust](https://laravel.com/rust), a Rust framework that brings Laravel's ideas to Rust: service providers, middleware, models, queues, Artisan-style commands. You create an app with `laravel new my-app --rust`, and it feels like Laravel from the first file you open.

**SimpleStats supports it from day one.** Today we release the official client crate, [`simplestats-laravel-rust-client`](https://crates.io/crates/simplestats-laravel-rust-client). It tracks everything our PHP client tracks, right inside your Rust app, and sends it to the same dashboard. You see which source, campaign and landing page brings visitors, which of them sign up, and which of them pay.

<!-- SCREENSHOT: Dashboard of a demo project running on Laravel for Rust (visitors, registrations, revenue, page views), "All Projects" or a single Rust project -->
![SimpleStats dashboard of a Laravel for Rust app](...)

---

## What Gets Tracked

- **Visitors,** once per day, with their UTM parameters, referrer, entry page, country and device.
- **Registrations,** linked to the channel and campaign the user came from.
- **Logins,** for daily, weekly and monthly active users. Session logins are detected automatically.
- **Payments,** one-time and recurring, attributed to the user's original channel. That is what powers revenue per campaign, MRR and ARR.
- **Page views,** with views per visitor, bounce rate and top pages. No JavaScript snippet needed.
- **Custom events and properties,** like `order_shipped` or `plan: pro`, for users and visitors.

All of it ends up on the same dashboard, with the same KPIs, reports and AI assistant as every other SimpleStats project.

---

## Setup in Three Steps

### 1. Add the crate

```bash
cargo add simplestats-laravel-rust-client
```

In your code, the crate is called `simplestats`.

### 2. Register the service provider

Add the provider in `src/app.rs` and tell it which model your users are:

```rust
// src/app.rs
Application::configure()
    .with_providers(|providers| {
        providers.add(simplestats::SimplestatsServiceProvider::new().track_users::<User>());
    })
```

Then implement the `TrackablePerson` trait on that model. Every method has a sensible default, so one line is enough:

```rust
// src/models/user.rs
impl simplestats::TrackablePerson for User {}
```

### 3. Add your API token

Create a project in SimpleStats and put its API token into your `.env`:

```bash
SIMPLESTATS_API_TOKEN=your-project-token
```

That's it. From the next request on, visitors, page views, registrations and logins show up in your dashboard. The crate sends its data through your app's queue, so keep a queue worker running (`laravel queue:work`), like you would for any other job.

To check your setup, run the status command:

```bash
laravel simplestats:status
```

It tells you whether your token works, the API is reachable and page views are on. The Laravel CLI passes the command on to your app, so `cargo run -- simplestats:status` does the same.

<!-- SCREENSHOT: Terminal output of `laravel simplestats:status` with all lines green -->
![Output of the simplestats:status command](...)

---

## Tracking Payments

Laravel for Rust has no Cashier yet, so there are no provider presets like in the PHP client. Instead, you implement the `TrackablePayment` trait on the model where you store your payments. That works with any provider: Stripe, Paddle, Mollie, or your own invoicing.

```rust
// src/app.rs
providers.add(
    simplestats::SimplestatsServiceProvider::new()
        .track_users::<User>()
        .track_payments::<Payment>(),
);
```

```rust
// src/models/payment.rs
use simplestats::{Person, TrackablePayment};

impl TrackablePayment for Payment {
    async fn tracking_person(&self) -> laravel::Result<Person> {
        let user = User::find_or_fail(self.user_id).await?;
        Ok(Person::from(&user))
    }

    fn tracking_gross(&self) -> f64 { self.gross as f64 } // in cents
    fn tracking_net(&self) -> f64 { self.net as f64 }     // in cents
    fn tracking_currency(&self) -> String { self.currency.clone() }
}
```

Every payment you create is now tracked and attributed to the source, campaign and landing page of the user who paid. For subscriptions, return the plan and interval from `tracking_subscription()`, and your MRR and ARR show up in the Subscriptions area.

Payments that are not final yet (pending, unpaid) can wait: override `passes_tracking_condition()` and `tracking_condition_changed()`, and the payment is tracked as soon as it is completed. The same works for users, for example to count a registration only after the email is verified.

---

## Custom Events and Properties

Want to know which channel brings users who actually ship orders, or how many of your new signups choose the Pro plan? Track it:

```rust
simplestats::track_custom_event(order.id.to_string(), "order_shipped", &user).await;

simplestats::track_custom_properties([("plan", "pro")], &user).await;
```

Custom events show up in their own Events group on the dashboard, and custom properties let you break down your visitors, registrations and revenue by plan, company or A/B test variant.

Logins through an API token can't be seen by the middleware. Track them with one call:

```rust
simplestats::track_login(&user).await;
```

---

## Privacy: Server-Side, GDPR-Compliant, No Cookie Banner

The crate runs on your server, not in your visitors' browser. That has a few nice side effects:

- **No cookie banner needed.** SimpleStats sets no cookies of its own and never stores IP addresses. Visitors are counted with an anonymous hash that changes every day.
- **Ad blockers can't block it.** There is no script for them to block, so you see all of your visitors, not just the ones without an ad blocker.
- **Bots stay out of your numbers.** Crawlers, uptime monitors, link previews and headless browsers are filtered before anything is sent. For the most precise detection, enable the optional `bot-detection` feature of the crate.

You can read more about how we handle data on our [compliance page](/compliance).

---

## One Dashboard for PHP and Rust

Both clients send to the same API. If you run a Laravel app on PHP and a new one on Rust, both are projects in the same team, side by side, with the same KPIs. You can compare them, filter them, or look at all of them at once.

<!-- SCREENSHOT: Project switcher or "All Projects" view with a PHP project and a Rust project next to each other -->
![A PHP and a Rust project in the same SimpleStats team](...)

---

## A Word on the Beta

Laravel for Rust is a brand-new framework and still a 0.x beta, so its APIs can change before 1.0. Our crate starts at 1.0 and follows semantic versioning: when the framework changes, we release an update of the crate, and we'll tell you in the release notes if you need to change anything.

If something doesn't work as expected in your app, please [open an issue on GitHub](https://github.com/simplestats-io/laravel-rust-client/issues). Early feedback helps us a lot.

---

Building something with Laravel for Rust? Add the crate, register the provider, and see which channel brings your paying customers from day one. The setup is on our [Laravel for Rust page](/laravel-rust-analytics), every option is explained in the [docs](/docs/laravel-rust.html), and the crate is open source under the MIT license on [GitHub](https://github.com/simplestats-io/laravel-rust-client).
