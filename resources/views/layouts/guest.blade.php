<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Inter', sans-serif;
                background: linear-gradient(135deg, #fafafa 0%, #e0f2fe 50%, #f0f9ff 100%);
                height: 100vh;
                overflow: hidden;
            }

            .main-container {
                width: 100%;
                max-width: 500px;
                padding: 20px;
            }

            .main-window {
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(40px);
                -webkit-backdrop-filter: blur(40px);
                border: 1px solid rgba(14, 165, 233, 0.18);
                border-radius: 24px;
                box-shadow: 0 40px 80px -30px rgba(14, 165, 233, 0.2),
                            0 0 0 1px rgba(14, 165, 233, 0.05);
                position: relative;
                overflow: hidden;
            }

            .glow-orb {
                position: absolute;
                border-radius: 50%;
                filter: blur(50px);
                opacity: 0.35;
                pointer-events: none;
            }

            .glow-1 {
                width: 280px;
                height: 280px;
                background: #0ea5e9;
                top: -70px;
                right: -70px;
            }

            .glow-2 {
                width: 230px;
                height: 230px;
                background: #22d3ee;
                bottom: -50px;
                left: -50px;
            }

            .top-bar {
                padding: 12px 24px;
                border-bottom: 1px solid rgba(148, 163, 184, 0.1);
                display: flex;
                align-items: center;
                justify-content: space-between;
            }

            .window-dots {
                display: flex;
                gap: 7px;
            }

            .window-dot {
                width: 10px;
                height: 10px;
                border-radius: 50%;
            }

            .status-badge {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 5px 12px;
                background: rgba(34, 197, 94, 0.1);
                border: 1px solid rgba(34, 197, 94, 0.25);
                border-radius: 9999px;
            }

            .status-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: #22c55e;
                animation: statusPulse 2s ease-in-out infinite;
            }

            @keyframes statusPulse {
                0%, 100% {
                    box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.2);
                }
                50% {
                    box-shadow: 0 0 0 6px rgba(34, 197, 94, 0);
                }
            }

            .logo-container {
                position: relative;
                display: inline-flex;
            }

            .logo-ring {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                width: 90px;
                height: 90px;
                border: 2px solid rgba(14, 165, 233, 0.18);
                border-radius: 50%;
                animation: ringPulse 3s ease-in-out infinite;
            }

            .logo-ring-2 {
                width: 110px;
                height: 110px;
                border-color: rgba(34, 211, 238, 0.14);
                animation-delay: -1.5s;
            }

            @keyframes ringPulse {
                0%, 100% {
                    transform: translate(-50%, -50%) scale(1);
                    opacity: 1;
                }
                50% {
                    transform: translate(-50%, -50%) scale(1.1);
                    opacity: 0.5;
                }
            }

            .logo-main {
                width: 64px;
                height: 64px;
                background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 50%, #22d3ee 100%);
                border-radius: 16px;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 18px 35px -10px rgba(14, 165, 233, 0.45),
                            0 0 0 1px rgba(255, 255, 255, 0.3) inset;
                position: relative;
                z-index: 10;
            }

            .btn-login {
                width: 100%;
                padding: 13px 36px;
                background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 100%);
                border: none;
                border-radius: 12px;
                color: white;
                font-size: 15px;
                font-weight: 700;
                cursor: pointer;
                transition: all 0.3s ease;
                box-shadow: 0 10px 28px -10px rgba(14, 165, 233, 0.55);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
            }

            .btn-login:hover {
                transform: translateY(-2px);
                box-shadow: 0 16px 35px -10px rgba(14, 165, 233, 0.65);
            }

            .input-group {
                position: relative;
            }

            .input-icon {
                position: absolute;
                left: 14px;
                top: 50%;
                transform: translateY(-50%);
                width: 20px;
                height: 20px;
                color: #64748b;
            }

            .form-input {
                width: 100%;
                padding: 14px 14px 14px 44px;
                border: 1px solid rgba(148, 163, 184, 0.3);
                border-radius: 12px;
                font-size: 14px;
                font-family: 'Inter', sans-serif;
                background: rgba(248, 250, 252, 0.7);
                transition: all 0.3s ease;
                outline: none;
            }

            .form-input:focus {
                border-color: #0ea5e9;
                box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
                background: #fff;
            }

            .checkbox-container {
                display: flex;
                align-items: center;
                gap: 8px;
                cursor: pointer;
            }

            .custom-checkbox {
                width: 18px;
                height: 18px;
                border: 2px solid rgba(148, 163, 184, 0.4);
                border-radius: 4px;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.2s ease;
                background: #fff;
            }

            .custom-checkbox.checked {
                background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 100%);
                border-color: transparent;
            }

            .tech-card {
                background: rgba(248, 250, 252, 0.85);
                border: 1px solid rgba(148, 163, 184, 0.18);
                border-radius: 12px;
                padding: 10px;
                transition: all 0.3s ease;
                aspect-ratio: 1 / 1;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                text-align: center;
            }

            .tech-card:hover {
                border-color: rgba(14, 165, 233, 0.35);
                background: rgba(224, 242, 254, 0.5);
                transform: translateY(-2px);
            }

            .tech-icon {
                width: 24px;
                height: 24px;
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: center;
                margin-bottom: 6px;
            }

            .tech-value {
                font-size: 11px;
                font-weight: 800;
                background: linear-gradient(135deg, #0f172a, #0ea5e9);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                line-height: 1;
                margin-bottom: 2px;
            }

            .tech-label {
                font-size: 6px;
                color: #64748b;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.3px;
            }

            .status-indicator {
                width: 5px;
                height: 5px;
                border-radius: 50%;
                margin-top: 3px;
            }

            .status-indicator.online {
                background: #22c55e;
                box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.2);
            }
        </style>
    </head>
    <body class="flex items-center justify-center">
        <div class="glow-orb glow-1"></div>
        <div class="glow-orb glow-2"></div>

        <div class="main-container">
            <div class="main-window">
                <div class="top-bar">
                    <div class="window-dots">
                        <div class="window-dot" style="background: #f87171;"></div>
                        <div class="window-dot" style="background: #fbbf24;"></div>
                        <div class="window-dot" style="background: #4ade80;"></div>
                    </div>
                    <div class="status-badge">
                        <div class="status-dot"></div>
                        <span style="font-size: 11px; font-weight: 700; color: #16a34a; text-transform: uppercase; letter-spacing: 1px;">Sistema Activo</span>
                    </div>
                </div>

                <div class="p-6 lg:p-7">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
</html>
