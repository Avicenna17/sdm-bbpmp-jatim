    <header class="sticky top-0 z-40 bg-white/95 backdrop-blur-md border-b border-slate-200/80 shadow-2xs transition-all">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between gap-2 sm:gap-4 min-h-[3.75rem] py-2 sm:py-0 sm:h-20">

                <a href="{{ route('dashboard') }}" class="flex items-center gap-2 sm:gap-4 min-w-0 group focus:outline-none sm:h-full py-0.5">
                    <div class="flex-shrink-0 flex items-center">
                        <img
                            src="{{ asset('images/logo-bbpmp-jatim.png') }}"
                            alt="Logo BBPMP Jatim"
                            class="h-7 min-[380px]:h-8 sm:h-9 md:h-10 lg:h-11 w-auto object-contain group-hover:scale-105 transition-transform duration-200"
                        />
                    </div>

                     <!-- <div class="flex-shrink-0 flex items-center">
                        <img
                            src="{{ asset('logo_bbpmp.png') }}"
                            alt="Logo BBPMP Jatim"
                            class="h-18 min-[380px]:h-8 sm:h-9 md:h-10 lg:h-18 w-auto object-contain group-hover:scale-105 transition-transform duration-200"
                        />
                    </div> -->

                    <!-- Divider -->
                    <div
                        class="w-0.5 bg-slate-400 flex-shrink-0 self-center mx-0.5 sm:mx-1.5"
                        style="width: 2px; min-width: 2px; height: 28px; background-color: #94a3b8; border-radius: 9999px;"
                        aria-hidden="true"
                    ></div>

                    <!-- Text Title & Subtitle -->
                    <div class="min-w-0 flex flex-col justify-center">
                        <h1 class="font-extrabold text-slate-900 leading-tight tracking-tight uppercase">
                            <span class="sm:hidden block text-[10px] min-[360px]:text-[11px] leading-tight">Portal Data</span>
                            <span class="sm:hidden block text-[10px] min-[360px]:text-[11px] text-slate-700 leading-tight">Kepegawaian</span>
                            <span class="hidden sm:inline sm:text-sm md:text-base lg:text-lg">Portal Data Kepegawaian BBPMP Jatim</span>
                        </h1>
                        <p class="text-xs text-slate-500 font-medium hidden md:block truncate">
                            Sistem Informasi DUK & Peta Kebutuhan Jabatan (ABK)
                        </p>
                    </div>
                </a>

                <div class="flex items-center gap-2.5 sm:gap-4 flex-shrink-0">
  
                    <div class="hidden md:flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold shadow-2xs whitespace-nowrap">
                        <span class="relative flex h-2 w-2 flex-shrink-0">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                        </span>
                        <span data-public-period>Periode • {{ $period?->label ?? 'Belum dipublikasikan' }}</span>
                    </div>

                    <a href="{{ route('filament.admin.auth.login') }}" class="group inline-flex items-center justify-center gap-2 p-2.5 sm:px-4 sm:py-2.5 rounded-xl bg-gradient-to-r from-blue-900 to-indigo-900 hover:from-blue-800 hover:to-indigo-800 text-white text-xs sm:text-sm font-semibold shadow-md shadow-blue-950/15 hover:shadow-lg hover:shadow-blue-900/25 transition-all duration-200 transform hover:-translate-y-0.5 whitespace-nowrap flex-shrink-0" title="Login Admin" aria-label="Login Admin">
                        <!-- Icon Login (Khusus Mode Mobile) -->
                        <svg class="w-4 h-4 text-amber-400 flex-shrink-0 sm:hidden group-hover:translate-x-0.5 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4m-5-4 5-5-5-5m5 5H3"/>
                        </svg>

                        <!-- Icon Gembok (Mode Desktop/Tablet) -->
                        <svg class="w-4 h-4 text-amber-400 flex-shrink-0 hidden sm:inline-block group-hover:rotate-12 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>

                        <span class="hidden sm:inline">Login Admin</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="md:hidden bg-emerald-50/85 border-t border-emerald-200/70">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 py-1.5 flex items-center justify-center gap-2 text-[11px] font-semibold text-emerald-800">
                <span class="relative flex h-2 w-2 flex-shrink-0">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                </span>
                <span data-public-period class="truncate">Periode • {{ $period?->label ?? 'Belum dipublikasikan' }}</span>
            </div>
        </div>
    </header>
