---
title: "SimpleStats vs Plausible: Which One Fits Your Laravel App?"
slug: "simplestats-vs-plausible"
date: "2026-12-08"
excerpt: "Plausible is a lightweight, privacy-friendly replacement for Google Analytics. SimpleStats is built for Laravel apps that want to know which campaigns bring signups and revenue. Here's an honest comparison of tracking, revenue, ad blockers, pricing and self-hosting."
tags:
  - Laravel
  - Comparison
  - Attribution
published: true
author_id: 1
---

If you're looking for a privacy-friendly Google Analytics alternative, Plausible is usually the first name you hear. Rightly so: it's simple, fast, open source and made in the EU.

So why does SimpleStats exist, and when is it the better pick for a Laravel app? The short answer: **Plausible tells you how your website is doing. SimpleStats tells you which marketing brings you paying customers.** They overlap on traffic, and they split on everything after the signup.

All facts about Plausible below are taken from its own website and docs, as of December 2026.

---

## Plausible in a Nutshell

[Plausible](https://plausible.io) is a website analytics tool. You add a small script to your pages and get a clean, one-page dashboard: visitors, pageviews, sources, UTM campaigns, top pages, countries and devices. On the Business plan you also get funnels, custom properties, a Stats API and revenue goals.

It counts visitors without cookies, using a daily rotating hash, and stores no IPs. Its data stays on servers in the EU.

If you want a privacy-friendly picture of your traffic, Plausible is a great tool.

## SimpleStats in a Nutshell

[SimpleStats](/) is analytics for Laravel apps, from the first visit to the last payment. It tracks visitors, registrations, logins and payments server-side through a Composer package, and links all of them together. So for every source and campaign you see not only the traffic, but the signups, the paying users and the revenue they brought.

---

## 1. Tracking: Script in the Browser vs. Package on the Server

Plausible tracks with a JavaScript snippet. It's tiny, but it's still a browser script, and its default domain is on the EasyPrivacy filter list that many ad blockers use. Plausible is open about this: its docs estimate that **typically 5 to 25% of visitors are missed** without a proxy, and they offer proxy guides for many setups, including one for Laravel.

SimpleStats runs inside your Laravel app:

```bash
composer require simplestats-io/laravel-client
```

The visit is recorded on your server, so there's no script for an ad blocker to block and no proxy to maintain. Like Plausible, it needs no cookie banner: visitors are counted with a daily rotating hash, and IPs and user agents are never stored.

Plausible also has a server-side Events API. It's useful for single events, but an event only joins a visit if it arrives with the same IP and user agent within 30 minutes of the visit, so it's no replacement for tracking the whole journey.

## 2. Revenue: Per Visit vs. Per Customer

This is the biggest difference.

Plausible's revenue goals (Business plan) attach an amount to a goal, for example a purchase on the thank-you page. The revenue is credited to the visit in which it happened, and Plausible deliberately doesn't link a person across visits. Its docs say it plainly: renewals, upgrades and refunds are not covered, and you should **use your billing tool for MRR, churn and refunds**. They also note that the revenue will read lower than in Stripe or Paddle.

For a shop with one-off purchases in the same visit, that can be enough. For a SaaS it misses most of the money: someone clicks your ad, signs up, starts a trial, pays two weeks later and renews every month after that.

SimpleStats is built for exactly that chain. The registration is linked to the visit that brought the user in, and every payment of that user, the first one and every renewal, is credited to the same source and campaign. You get revenue, ARPU, paying users, MRR and retention per channel, and with your ad spend entered, ROAS, CAC and profit per campaign. Payments are tracked by implementing one contract on your payment model, or without code for [supported providers](/blog/track-stripe-paddle-mollie-polar-payments-laravel) like Cashier, Paddle or Lemon Squeezy.

## 3. Users: Anonymous Traffic vs. Your Actual Signups

Plausible counts traffic. It has no concept of a registered user, and its custom properties must not contain personal data. That's a deliberate choice, and a good one for a website tool.

A Laravel app, though, knows its users. SimpleStats uses that: it tracks registrations and logins, so you get daily, weekly and monthly active users, retention cohorts per channel, and a user list that shows where each user came from and how much revenue they brought. The data stays pseudonymous to SimpleStats, linked by an ID from your app, not by name or email.

## 4. Pricing and Self-Hosting

| | SimpleStats | Plausible |
|---|---|---|
| **Free plan** | Yes, 5,000 events per month | No, 30-day free trial |
| **Billed by** | Events (visitors, signups, logins, payments). Page views are free | Pageviews |
| **Revenue tracking** | All plans | Business plan |
| **Self-hosted** | Yes, AGPL-3.0, all features | Community Edition, AGPL-3.0, without funnels and revenue goals |

Plausible's paid plans start at $9 per month for 10,000 pageviews (Starter), revenue goals need the Business plan from $19 per month. Our plans are on the [pricing page](/#pricing).

---

## At a Glance

| | SimpleStats | Plausible |
|---|---|---|
| **Focus** | Attribution from visit to revenue | Privacy-friendly website analytics |
| **Built for** | Laravel (plus a plain PHP client) | Any website |
| **Tracking** | Server-side | Client-side script, Events API for single events |
| **Ad blockers** | Not affected | Blocked by default lists, proxy recommended |
| **Registrations and logins** | Yes | No |
| **Revenue** | Per customer, incl. renewals, MRR | Per visit, no renewals or refunds |
| **ROAS, CAC per campaign** | Yes | No |
| **Cookie banner needed** | No | No |
| **Open source** | Yes (AGPL-3.0) | Yes (AGPL-3.0) |

---

## So, Which One Should You Pick?

**Pick Plausible** for a content site, a blog or a marketing site without user accounts, where you want a clean, privacy-friendly traffic dashboard. It's excellent at that.

**Pick SimpleStats** if you run a Laravel app with signups or payments and want to know which channels bring customers who pay, and keep paying. That's the question it's built to answer.

They also work side by side: some teams keep Plausible on their marketing site and use SimpleStats for the app. If your marketing site isn't built with Laravel, SimpleStats can [track it too](/blog/track-nextjs-webflow-framer-site-laravel-analytics).

[Start for free](/register) and see which of your campaigns actually make money.
