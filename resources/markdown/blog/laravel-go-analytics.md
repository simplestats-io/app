---
title: "Analytics for Laravel Go: SimpleStats Supports It from Day One"
slug: "laravel-go-analytics"
date: "2026-12-03"
excerpt: "Laravel Go just launched, and SimpleStats supports it from day one. The official Go client tracks visitors, registrations, logins, payments and page views right inside your Go app, server-side and without a cookie banner. Install it in three steps and see which channel brings your paying customers."
tags:
  - Laravel
  - Go
  - Server-Side Tracking
  - Integrations
  - Product Update
published: true
author_id: 1
---

Laravel just released [Laravel Go](https://laravel.com/go), a Go framework that brings Laravel's ideas to Go: packages, middleware, models, queues, Artisan-style commands. You create an app with `laravel new my-app --go`, and it feels like Laravel from the first file you open.

**SimpleStats supports it from day one.** Today we release the official Go client, [`github.com/simplestats-io/laravel-go-client`](https://github.com/simplestats-io/laravel-go-client). It tracks everything our PHP client tracks, right inside your Go app, and sends it to the same dashboard. You see which source, campaign and landing page brings visitors, which of them sign up, and which of them pay.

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

### 1. Add the module

```bash
go get github.com/simplestats-io/laravel-go-client@latest
```

In your code, the package is called `simplestats`.

### 2. Register the package

Add the package in `bootstrap/app.go` and tell it which model your users are:

```go
// bootstrap/app.go
import simplestats "github.com/simplestats-io/laravel-go-client"

Packages: []laravel.Package{
	simplestats.New(
		simplestats.TrackUsers[models.User](),
	),
},
```

Your user model needs no extra methods. The client reads its key as the user's id and its `CreatedAt` field as the registration time. If your model stores them differently, add a `TrackingID()` or `TrackingTime()` method and the client uses that instead.

### 3. Add your API token

Create a project in SimpleStats and put its API token into your `.env`:

```bash
SIMPLESTATS_API_TOKEN=your-project-token
```

That's it. From the next request on, visitors, page views, registrations and logins show up in your dashboard. The client sends its data through your app's queue, so keep a queue worker running (`laravel queue:work`), like you would for any other job.

To check your setup, run the status command:

```bash
laravel simplestats:status
```

It tells you whether your token works, the API is reachable and page views are on. The Laravel CLI passes the command on to your app, so `go run . simplestats:status` does the same.

---

## Tracking Payments

Laravel Go has no Cashier yet, so there are no provider presets like in the PHP client. Instead, you implement the `TrackablePayment` interface on the model where you store your payments. That works with any provider: Stripe, Paddle, Mollie, or your own invoicing.

```go
// bootstrap/app.go
simplestats.New(
	simplestats.TrackUsers[models.User](),
	simplestats.TrackPayments[models.Payment](),
),
```

```go
// models/payment.go
func (p *Payment) TrackingPerson(ctx context.Context) (simplestats.Person, error) {
	user, err := model.Find[User](ctx, p.UserID)
	if err != nil {
		return nil, err
	}

	return simplestats.User(&user), nil
}

func (p *Payment) TrackingGross() int64     { return p.Gross } // in cents
func (p *Payment) TrackingNet() int64       { return p.Net }   // in cents
func (p *Payment) TrackingCurrency() string { return p.Currency }
```

Every payment you create is now tracked and attributed to the source, campaign and landing page of the user who paid. For guest checkouts, return `simplestats.Visitor{Hash: ...}` instead of a user, and the payment is attributed to the visit. For subscriptions, return the plan and interval from `TrackingSubscription()`, and your MRR and ARR show up in the Subscriptions area.

Payments that are not final yet (pending, unpaid) can wait: add a `PassesTrackingCondition()` method plus `WatchTrackingFields()` with the columns it depends on, and the payment is tracked as soon as an update completes it. The same works for users, for example to count a registration only after the email is verified.

---

## Custom Events and Properties

Want to know which channel brings users who actually ship orders, or how many of your new signups choose the Pro plan? Track it:

```go
simplestats.TrackCustomEvent(r, fmt.Sprint(order.ID), "order_shipped", simplestats.User(&user))

simplestats.TrackCustomProperties(r, map[string]any{"plan": "pro"}, simplestats.User(&user))
```

The first argument is the request, and the order id makes the event unique, so a retry never counts it twice. Custom events show up in their own Events group on the dashboard, and custom properties let you break down your visitors, registrations and revenue by plan, company or A/B test variant.

Logins through an API token are not part of a session. Track them with one call:

```go
simplestats.TrackLogin(r, &user)
```

---

## Privacy: Server-Side, GDPR-Compliant, No Cookie Banner

The client runs on your server, not in your visitors' browser. That has a few nice side effects:

- **No cookie banner needed.** SimpleStats sets no cookies of its own and never stores IP addresses. It only uses the session your app already has, and visitors are counted with an anonymous hash that changes every day.
- **Ad blockers can't block it.** There is no script for them to block, so you see all of your visitors, not just the ones without an ad blocker.
- **Bots stay out of your numbers.** Crawlers, uptime monitors, link previews and headless browsers are filtered before anything is sent.

You can read more about how we handle data on our [compliance page](/compliance).

---

## One Dashboard for PHP, Rust and Go

All of our clients send to the same API. If you run a Laravel app on PHP, one on [Rust](/blog/laravel-rust-analytics) and a new one on Go, they are all projects in the same team, side by side, with the same KPIs. You can compare them, filter them, or look at all of them at once.

---

## A Word on the Beta

Laravel Go is a brand-new framework and still a 0.x beta, so its APIs can change before 1.0. Our module starts at 1.0 and follows semantic versioning: when the framework changes, we release an update of the module, and we'll tell you in the release notes if you need to change anything.

If something doesn't work as expected in your app, please [open an issue on GitHub](https://github.com/simplestats-io/laravel-go-client/issues). Early feedback helps us a lot.

---

Building something with Laravel Go? Add the module, register the package, and see which channel brings your paying customers from day one. The setup is on our [Laravel Go page](/laravel-go-analytics), every option is explained in the [docs](/docs/laravel-go.html), and the module is open source under the MIT license on [GitHub](https://github.com/simplestats-io/laravel-go-client).
