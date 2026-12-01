# ADR-0003: Laravel 13 / PHP 8.4 baseline

**Status:** Accepted · 2026-10-03

## Context
The master prompt specifies "Laravel 12+" and "PHP 8.4+". In October 2026 Laravel 13 is the current major release; Laravel 12 is in its security-fix window.

## Decision
Start on **Laravel 13** with **PHP 8.4** in all images and CI. The codebase stays compatible with PHP 8.3 (the minimum Laravel 13 supports) so developers on 8.3 can run tests locally.

## Consequences
A full support window for a new enterprise product; no upgrade project in the first year. Packages are limited to those supporting Laravel 13 (Sanctum 4.3+ does).
