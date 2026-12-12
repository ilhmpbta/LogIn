# LacakWaskitha - SmartLog App

## Kelompok 2

| No  | Nama                           | NRP        |
| --- | ------------------------------ | ---------- |
| 1   | Joaquin Fairuz Nawfal Ismono   | 5025241106 |
| 2   | Muhammad Zahran Rizki Primanda | 5025241107 |
| 3   | Hasan Abdurrahman              | 5025241114 |
| 4   | Bintang Ilham Pabeta           | 5025241152 |
| 5   | Felix Aldorino                 | 5025241162 |

## Overview

**LacakWaskitha** adalah aplikasi **Autonomous SOC Analyst / Agentic AI SIEM** berbasis **Laravel 13**, **Vue 3 (Inertia.js)**, **Laravel Reverb**, dan **Prism PHP**. Aplikasi ini bertujuan untuk memantau keamanan infrastruktur sistem secara _real-time/live_, dengan mendeteksi serangan melalui ruleset berbasis _threshold_ dan _time-window_ untuk menentukan tingkat bahaya serangan tersebut , serta melakukan investigasi secara otomatis dan melakukan mitigasi terhadap insiden tersebut menggunakan bantuan **AI Agent**.

| #   | Fungsi Utama            | Deskripsi Singkat                                             | Lokasi                                                                                                            |
| --- | ----------------------- | ------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| 1   | Log Ingestion & Parsing | Terima log via API (`ingest`/`telemetry`) & CLI `tail:log`    | [§1](#1-log-ingestion--parser-api--cli) · [`routes/api.php`](routes/api.php)                                      |
| 2   | Correlation Engine      | Evaluasi _threshold_ rule & picu insiden otomatis             | [§2](#2-mesin-korelasi-deterministik) · [`CorrelationEngine.php`](app/Services/Correlation/CorrelationEngine.php) |
| 3   | ReAct AI Agent & Tools  | Investigasi otonom, cek firewall, & blokir IP penyerang       | [§3](#3-react-ai-agent--mitigasi-otomatis) · [`AnalyzeIncidentJob.php`](app/Jobs/AnalyzeIncidentJob.php)          |
| 4   | Real-Time SOC Dashboard | Streaming log, insiden, _thought stream_ AI, & manajemen rule | [§4](#4-dashboard-real-time--keamanan-akun) · [`routes/web.php`](routes/web.php)                                  |

---

## Setup

**Membutuhkan PHP 8.5**

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

`.env` minimal:

```dotenv
APP_NAME=LogIn
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database

APP_AGENT_SECRET=ganti-dengan-token-rahasia-anda

OPENAI_API_KEY=<isi-dengan-api-key-asli>
OPENAI_URL=https://senopati.lab-alpro.com/llm-gateway/v1
OPENAI_MODEL="qwen3:14b"

REVERB_APP_ID=login-app
REVERB_APP_KEY=login-key
REVERB_APP_SECRET=login-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Jalankan seluruh layanan pada terminal terpisah:

```bash
# Web server & Vite HMR
composer dev

# Queue worker
php artisan queue:work --queue=ingestion,correlation,agents --sleep=1 --tries=3 --timeout=60

# Laravel Reverb
php artisan reverb:start
```
