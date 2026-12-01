---
title: "SimpleStats vs Fathom Analytics: Which One Fits Your Laravel App?"
slug: "simplestats-vs-fathom"
date: "2027-01-12"
excerpt: "Fathom is a simple, privacy-first website analytics tool with one plan and every feature included. SimpleStats is built for Laravel apps that want to know which campaigns bring signups and revenue. Here's an honest comparison."
tags:
  - Laravel
  - Comparison
  - Attribution
published: true
author_id: 1
---

Fathom Analytics has a loyal following among indie hackers and Laravel developers, and for good reason: it's simple, privacy-first, and every plan includes every feature.

So when does SimpleStats make more sense for a Laravel app? The short answer: **Fathom shows you how your website is doing. SimpleStats shows you which marketing brings you paying customers.** Both count your traffic. Only one follows a visitor through signup and payment.

All facts about Fathom below are taken from its own website and docs, as of December 2026.

---

## Fathom in a Nutshell

[Fathom](https://usefathom.com) is a website analytics tool from Canada. You add a script to your site and get a clean dashboard with visitors, pageviews, referrers, UTM campaigns, pages, countries and devices. You can track events and give them a value, connect Google Search Console, share dashboards and read your data through an API.

It counts visitors without cookies, with a daily rotating hash, and doesn't keep raw IPs. Visitors from the EU are processed on EU servers by default.

Pricing is refreshingly simple: one plan, every feature, priced by pageviews, starting at $15 per month for 100,000 pageviews. There's a 7-day trial and no free plan.

## SimpleStats in a Nutshell

[SimpleStats](/) is analytics for Laravel apps, from the first visit to the last payment. It tracks visitors, registrations, logins and payments server-side through a Composer package and links them together. So for every source and campaign you see the traffic, the signups, the paying users and the revenue they brought.

---

## 1. Tracking: Script vs. Server

Fathom tracks with a JavaScript script loaded from its CDN. Its domains are on the EasyPrivacy filter list, so browsers with a common ad blocker don't send any data. Fathom used to offer custom domains to get around that, but stopped in 2023 because blockers caught those, too. Its API is for reading stats and managing sites. There's no endpoint to send pageviews or events from your server.

SimpleStats runs inside your Laravel app:

```bash
composer require simplestats-io/laravel-client
```

Every visit is recorded on your server, so ad blockers have nothing to block. No cookie banner is needed either: visitors are counted with a daily rotating hash, and IPs and user agents are never stored.

## 2. Revenue: Event Values vs. Customers

Fathom lets you attach a value to an event, for example the amount of a purchase on your thank-you page. The value belongs to that event in that visit. Fathom has no concept of a customer, so a renewal next month, an upgrade or a refund can't be traced back to the campaign that brought the customer in.

For a SaaS that's where most of the money is. Someone clicks your ad, signs up, pays two weeks later and renews every month after that.

SimpleStats follows that whole chain. The registration is linked to the visit that brought the user in, and every payment of that user, the first and every renewal, is credited to the same source and campaign. You get revenue, ARPU, paying users, MRR and retention per channel. Add your ad spend and you see ROAS, CAC and profit per campaign. Payments come in by implementing one contract on your payment model, or without code for [supported providers](/blog/track-stripe-paddle-mollie-polar-payments-laravel) like Cashier, Paddle or Lemon Squeezy.

## 3. Signups and Active Users

Fathom counts traffic and events. It doesn't know which visitor became a registered user, and that's intended: it's a website tool, and it asks you to keep personal data out of URLs and events.

Your Laravel app knows its users, and SimpleStats builds on that. It tracks registrations and logins, so you get conversion rates per channel, daily, weekly and monthly active users, retention cohorts, and a user list that shows where each user came from and how much revenue they brought. Users are linked by an ID from your app, not by name or email.

## 4. Funnels and Pricing

Fathom has no funnel feature. In SimpleStats the funnel from visitor to registration to paying user is the core of the dashboard, per channel and per campaign, with conversion rates between every step.

| | SimpleStats | Fathom |
|---|---|---|
| **Free plan** | Yes, 5,000 events per month | No, 7-day trial |
| **Billed by** | Events (visitors, signups, logins, payments). Page views are free | Pageviews |
| **Self-hosted** | Yes, AGPL-3.0, all features | No (only the old Fathom Lite) |

Our plans are on the [pricing page](/#pricing).

---

## At a Glance

| | SimpleStats | Fathom |
|---|---|---|
| **Focus** | Attribution from visit to revenue | Privacy-first website analytics |
| **Built for** | Laravel (plus a plain PHP client) | Any website |
| **Tracking** | Server-side | Client-side script |
| **Ad blockers** | Not affected | Blocked by default lists |
| **Registrations and logins** | Yes | No |
| **Revenue** | Per customer, incl. renewals, MRR | Event values per visit |
| **ROAS, CAC per campaign** | Yes | No |
| **Google Search Console** | Yes | Yes |
| **Cookie banner needed** | No | No |
| **Open source, self-hostable** | Yes (AGPL-3.0) | No |

---

## So, Which One Should You Pick?

**Pick Fathom** for a website, blog or marketing site where you want a simple, privacy-first traffic dashboard with every feature in one plan. It does that really well.

**Pick SimpleStats** if you run a Laravel app with signups or payments and want to know which channels bring customers who pay, and keep paying.

You can also combine them: Fathom on a marketing site, SimpleStats in the app. And if your marketing site isn't built with Laravel, SimpleStats can [track that, too](/blog/track-nextjs-webflow-framer-site-laravel-analytics).

[Start for free](/register) and see which of your campaigns actually make money.
