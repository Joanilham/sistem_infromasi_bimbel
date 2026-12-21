<script src="{{ asset('vendor/apexcharts/apexcharts.min.js') }}"></script>
<script>
    if (window.renderDashboardCharts) {
        document.removeEventListener('DOMContentLoaded', window.renderDashboardCharts);
    }

    window.__apexChartsLocalSrc = @json(asset('vendor/apexcharts/apexcharts.min.js'));
    window.__apexChartsLoadingPromise = null;

    window.ensureApexChartsLoaded = function () {
        if (typeof window.ApexCharts !== 'undefined') {
            return Promise.resolve(true);
        }
        if (window.__apexChartsLoadingPromise) {
            return window.__apexChartsLoadingPromise;
        }

        window.__apexChartsLoadingPromise = new Promise((resolve) => {
            const existing = document.querySelector('script[data-apexcharts-loader="1"]');
            if (existing) {
                existing.addEventListener('load', () => resolve(typeof window.ApexCharts !== 'undefined'), { once: true });
                existing.addEventListener('error', () => resolve(false), { once: true });
                return;
            }

            const script = document.createElement('script');
            script.src = window.__apexChartsLocalSrc;
            script.async = true;
            script.defer = true;
            script.dataset.apexchartsLoader = '1';
            script.onload = () => resolve(typeof window.ApexCharts !== 'undefined');
            script.onerror = () => resolve(false);
            document.head.appendChild(script);
        }).finally(() => {
            // Izinkan percobaan ulang berikutnya jika gagal.
            if (typeof window.ApexCharts === 'undefined') {
                window.__apexChartsLoadingPromise = null;
            }
        });

        return window.__apexChartsLoadingPromise;
    };

    window.renderChartFallback = function (container, title, labels, seriesList, valueFormatter, loading) {
        if (!container) return;

        const formatVal = valueFormatter || ((v) => String(v));
        const headers = seriesList.map((s) => `<th class="px-3 py-2 text-right font-bold text-slate-600 dark:text-slate-300">${s.name}</th>`).join('');
        const rows = (labels || []).map((label, idx) => {
            const cols = seriesList.map((s) => `<td class="px-3 py-1.5 text-right font-semibold text-slate-700 dark:text-slate-200">${formatVal((s.data && s.data[idx]) ?? 0)}</td>`).join('');
            return `<tr class="border-t border-slate-100 dark:border-zinc-800"><td class="px-3 py-1.5 text-slate-600 dark:text-slate-300">${label}</td>${cols}</tr>`;
        }).join('');

        const message = loading
            ? `Sedang mencoba memuat ulang grafik ${title}...`
            : `Grafik ${title} tidak dapat dimuat. Menampilkan ringkasan tabel sebagai pengganti.`;
        const buttonLabel = loading ? 'Memuat...' : 'Coba Muat Ulang Grafik';
        const disabled = loading ? 'disabled' : '';

        container.innerHTML = `
            <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/50 dark:bg-amber-950/30">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-amber-800 dark:text-amber-200">
                        ${message}
                    </p>
                    <button type="button" ${disabled} onclick="window.retryDashboardCharts()" class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-700 transition-colors disabled:opacity-60 disabled:cursor-not-allowed">
                        ${buttonLabel}
                    </button>
                </div>
                <div class="max-h-56 overflow-auto rounded-lg border border-slate-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 dark:bg-zinc-800/70">
                            <tr>
                                <th class="px-3 py-2 text-left font-bold text-slate-600 dark:text-slate-300">Bulan</th>
                                ${headers}
                            </tr>
                        </thead>
                        <tbody>${rows || '<tr><td colspan="3" class="px-3 py-3 text-center text-slate-400">Belum ada data.</td></tr>'}</tbody>
                    </table>
                </div>
            </div>
        `;
    };

    window.retryDashboardCharts = function () {
        const chartLabels = @json($chartLabels);
        const pesertaSeries = [{
            name: 'Peserta Masuk',
            data: @json($chartPesertaMasuk)
        }, {
            name: 'Peserta Keluar',
            data: @json($chartPesertaKeluar)
        }];
        const keuanganSeries = [{
            name: 'Uang Masuk',
            data: @json($chartUangMasuk)
        }, {
            name: 'Uang Keluar',
            data: @json($chartUangKeluar)
        }];
        const containerPeserta = document.querySelector("#chart-peserta-didik");
        const containerKeuangan = document.querySelector("#chart-keuangan");

        window.renderChartFallback(containerPeserta, 'Perkembangan Siswa', chartLabels, pesertaSeries, (v) => `${v} Siswa`, true);
        window.renderChartFallback(containerKeuangan, 'Arus Kas Bimbel', chartLabels, keuanganSeries, (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v), true);

        window.ensureApexChartsLoaded().then((ok) => {
            if (ok && typeof window.ApexCharts !== 'undefined') {
                window.renderDashboardCharts();
            } else {
                window.renderChartFallback(containerPeserta, 'Perkembangan Siswa', chartLabels, pesertaSeries, (v) => `${v} Siswa`, false);
                window.renderChartFallback(containerKeuangan, 'Arus Kas Bimbel', chartLabels, keuanganSeries, (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v), false);
            }
        });
    };

    window.renderDashboardCharts = function () {
        const isDark = document.documentElement.classList.contains('dark');
        const gridColor = isDark ? '#334155' : '#f1f5f9';
        const chartLabels = @json($chartLabels);
        const pesertaSeries = [{
            name: 'Peserta Masuk',
            data: @json($chartPesertaMasuk)
        }, {
            name: 'Peserta Keluar',
            data: @json($chartPesertaKeluar)
        }];
        const keuanganSeries = [{
            name: 'Uang Masuk',
            data: @json($chartUangMasuk)
        }, {
            name: 'Uang Keluar',
            data: @json($chartUangKeluar)
        }];

        const containerPeserta = document.querySelector("#chart-peserta-didik");
        const containerKeuangan = document.querySelector("#chart-keuangan");

        if (typeof window.ApexCharts === 'undefined') {
            window.renderChartFallback(containerPeserta, 'Perkembangan Siswa', chartLabels, pesertaSeries, (v) => `${v} Siswa`);
            window.renderChartFallback(containerKeuangan, 'Arus Kas Bimbel', chartLabels, keuanganSeries, (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v));
            return;
        }

        // 1. Chart Peserta Didik
        var optionsPeserta = {
            series: pesertaSeries,
            chart: {
                type: 'bar',
                height: 320,
                toolbar: { show: false },
                fontFamily: 'Plus Jakarta Sans, sans-serif'
            },
            plotOptions: {
                bar: {
                    horizontal: false,
                    columnWidth: '55%',
                    borderRadius: 4
                },
            },
            colors: ['#1D4ED8', '#F43F5E'], // Royal Blue & Rose
            dataLabels: { enabled: false },
            stroke: {
                show: true,
                width: 2,
                colors: ['transparent']
            },
            xaxis: {
                categories: chartLabels,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: {
                    style: { colors: '#94a3b8', fontSize: '11px', fontWeight: 600 }
                }
            },
            yaxis: {
                forceNiceScale: true,
                decimalsInFloat: 0,
                labels: {
                    formatter: function (val) {
                        return parseInt(val);
                    },
                    style: { colors: '#94a3b8', fontSize: '11px', fontWeight: 600 }
                }
            },
            grid: {
                borderColor: gridColor,
                strokeDashArray: 4,
                xaxis: { lines: { show: false } },
                yaxis: { lines: { show: true } }
            },
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                fontWeight: 700,
                fontSize: '12px',
                labels: { colors: '#64748b' }
            },
            tooltip: {
                theme: isDark ? 'dark' : 'light',
                y: {
                    formatter: function (val) {
                        return val + " Siswa"
                    }
                }
            }
        };

        if (containerPeserta) {
            try {
                if (window.chartPesertaInstance) {
                    try { window.chartPesertaInstance.destroy(); } catch(e){}
                }
                containerPeserta.innerHTML = '';
                window.chartPesertaInstance = new window.ApexCharts(containerPeserta, optionsPeserta);
                window.chartPesertaInstance.render();
            } catch (e) {
                console.warn('Gagal merender grafik peserta didik:', e);
                window.renderChartFallback(containerPeserta, 'Perkembangan Siswa', chartLabels, pesertaSeries, (v) => `${v} Siswa`);
            }
        }

        // 2. Chart Keuangan
        var optionsKeuangan = {
            series: keuanganSeries,
            chart: {
                type: 'bar',
                height: 320,
                toolbar: { show: false },
                fontFamily: 'Plus Jakarta Sans, sans-serif'
            },
            plotOptions: {
                bar: {
                    horizontal: false,
                    columnWidth: '55%',
                    borderRadius: 4
                },
            },
            colors: ['#10B981', '#F43F5E'], // Emerald & Rose
            dataLabels: { enabled: false },
            stroke: {
                show: true,
                width: 2,
                colors: ['transparent']
            },
            xaxis: {
                categories: chartLabels,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: {
                    style: { colors: '#94a3b8', fontSize: '11px', fontWeight: 600 }
                }
            },
            yaxis: {
                labels: {
                    formatter: function (value) {
                        if (value >= 1000000000) return "Rp" + (value / 1000000000).toFixed(1).replace(/\.0$/, '') + "M";
                        if (value >= 1000000) return "Rp" + (value / 1000000).toFixed(1).replace(/\.0$/, '') + "Jt";
                        if (value >= 1000) return "Rp" + (value / 1000).toFixed(1).replace(/\.0$/, '') + "K";
                        return "Rp" + value;
                    },
                    style: { colors: '#94a3b8', fontSize: '11px', fontWeight: 600 }
                }
            },
            grid: {
                borderColor: gridColor,
                strokeDashArray: 4,
                xaxis: { lines: { show: false } },
                yaxis: { lines: { show: true } }
            },
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                fontWeight: 700,
                fontSize: '12px',
                labels: { colors: '#64748b' }
            },
            tooltip: {
                theme: isDark ? 'dark' : 'light',
                y: {
                    formatter: function (value) {
                        return "Rp " + new Intl.NumberFormat('id-ID').format(value);
                    }
                }
            }
        };

        if (containerKeuangan) {
            try {
                if (window.chartKeuanganInstance) {
                    try { window.chartKeuanganInstance.destroy(); } catch(e){}
                }
                containerKeuangan.innerHTML = '';
                window.chartKeuanganInstance = new window.ApexCharts(containerKeuangan, optionsKeuangan);
                window.chartKeuanganInstance.render();
            } catch (e) {
                console.warn('Gagal merender grafik keuangan:', e);
                window.renderChartFallback(containerKeuangan, 'Arus Kas Bimbel', chartLabels, keuanganSeries, (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v));
            }
        }
    };

    document.addEventListener('DOMContentLoaded', window.renderDashboardCharts);

    // Fallback: render after a short delay if turbo:load is missed
    setTimeout(() => {
        if (document.querySelector("#chart-peserta-didik") && !document.querySelector("#chart-peserta-didik").innerHTML.trim()) {
            window.renderDashboardCharts();
        }
    }, 150);


    window.dashboardClock = () => ({
        time: '00:00:00',
        date: 'Memuat...',
        zonaWaktu: 'WIB',

        init() {
            this.updateClock();
            setInterval(() => this.updateClock(), 1000);
        },

        updateClock() {
            const now = new Date();

            this.time = now.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false
            }).replace(/\./g, ':');

            this.date = now.toLocaleDateString('id-ID', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });

            const offset = -now.getTimezoneOffset() / 60;
            if (offset === 7) this.zonaWaktu = 'Waktu Indonesia Barat (WIB)';
            else if (offset === 8) this.zonaWaktu = 'Waktu Indonesia Tengah (WITA)';
            else if (offset === 9) this.zonaWaktu = 'Waktu Indonesia Timur (WIT)';
            else this.zonaWaktu = 'Waktu Lokal: GMT' + (offset > 0 ? '+' : '') + offset;
        }
    });
</script>