<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Sistema de Gestión - Planta de Agua</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Styles -->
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
            max-width: 1000px;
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

            0%,
            100% {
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

            0%,
            100% {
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
            padding: 11px 32px;
            background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 100%);
            border: none;
            border-radius: 12px;
            color: white;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 8px 24px -10px rgba(14, 165, 233, 0.55);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 32px -10px rgba(14, 165, 233, 0.65);
        }

        .pipeline {
            height: 4px;
            background: linear-gradient(90deg, #38bdf8, #0ea5e9, #38bdf8);
            border-radius: 2px;
            position: relative;
            overflow: hidden;
        }

        .pipeline::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.8), transparent);
            animation: flow 2s linear infinite;
        }

        @keyframes flow {
            0% {
                left: -100%;
            }

            100% {
                left: 100%;
            }
        }

        .tech-card {
            background: rgba(248, 250, 252, 0.85);
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 10px;
            padding: 5px;
            width: 80px;
            height: 80px;
            transition: all 0.3s ease;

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
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 5px;
        }

        .tech-value {
            font-size: 12px;
            font-weight: 800;
            background: linear-gradient(135deg, #0f172a, #0ea5e9);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            line-height: 1;
            margin-bottom: 2px;
        }

        .tech-label {
            font-size: 7px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .tech-container {
    display: grid;
    grid-template-columns: repeat(2, 80px);
    gap: 10px;
    justify-content: center;
    align-content: center;
    

}

        .status-indicator {
            width: 6px;
            height: 6px;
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

            <div class="p-5 lg:p-5">
                <div class="flex flex-col lg:flex-row items-center gap-1">
                    <div class="flex-1 w-full text-center lg:text-center">
                        <div class="logo-container inline-flex mb-4 mx-auto lg:mx-0">
                            <div class="logo-ring"></div>
                            <div class="logo-ring logo-ring-2"></div>
                            <div class="logo-main">
                                <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
                                </svg>
                            </div>
                        </div>

                        <h1 class="text-xl lg:text-2xl font-bold text-slate-900 mb-1">Planta de Agua</h1>
                        <p class="text-xs text-slate-600 mb-4">Sistema de Gestión Industrial Inteligente</p>

                        <div class="pipeline mb-4"></div>

                        @if (Route::has('login'))
                        @auth
                        <a href="{{ url('/dashboard') }}" class="btn-login">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path>
                            </svg>
                            Ir al Dashboard
                        </a>
                        @else
                        <a href="{{ route('login') }}" class="btn-login">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013-3v1"></path>
                            </svg>
                            Iniciar Sesión
                        </a>
                        @endauth
                        @endif
                    </div>

                    <div  class="flex-1 w-full">
                        <div class="tech-container" class="grid grid-cols-4 gap-2.5">
                            <div class="tech-card">
                                <div  class="tech-icon bg-gradient-to-br from-sky-500/10 to-sky-400/10">
                                    <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">7.2</p>
                                <p class="tech-label">pH</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-cyan-500/10 to-cyan-400/10">
                                    <svg class="w-4 h-4 text-cyan-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">0.5</p>
                                <p class="tech-label">Cloro</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-blue-500/10 to-blue-400/10">
                                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">4.2</p>
                                <p class="tech-label">Presión</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-emerald-500/10 to-emerald-400/10">
                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">245</p>
                                <p class="tech-label">Caudal</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-violet-500/10 to-violet-400/10">
                                    <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">2/2</p>
                                <div class="status-indicator online"></div>
                                <p class="tech-label">Bombas</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-orange-500/10 to-orange-400/10">
                                    <svg class="w-4 h-4 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">22°C</p>
                                <p class="tech-label">Temp</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-indigo-500/10 to-indigo-400/10">
                                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">8/8</p>
                                <div class="status-indicator online"></div>
                                <p class="tech-label">Sensores</p>
                            </div>

                            <div class="tech-card">
                                <div class="tech-icon bg-gradient-to-br from-teal-500/10 to-teal-400/10">
                                    <svg class="w-4 h-4 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                                    </svg>
                                </div>
                                <p class="tech-value">78%</p>
                                <p class="tech-label">Reservorio</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>