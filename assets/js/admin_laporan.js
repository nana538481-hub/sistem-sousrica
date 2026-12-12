const __laporanEl = document.getElementById('laporanData');
const __laporanData = __laporanEl ? JSON.parse(__laporanEl.textContent || '{}') : {};
const labelTren = __laporanData.labelTren || [];
const nilaiTren = __laporanData.nilaiTren || [];
const labelMetode = __laporanData.labelMetode || [];
const nilaiMetode = __laporanData.nilaiMetode || [];
const labelJenis = __laporanData.labelJenis || [];
const nilaiJenis = __laporanData.nilaiJenis || [];
const labelKategori = __laporanData.labelKategori || [];
const nilaiKategori = __laporanData.nilaiKategori || [];

Chart.defaults.font.family = "'Segoe UI', Arial, sans-serif";
Chart.defaults.color = "#857773";

/* GRAFIK PENDAPATAN */

if(document.getElementById('grafikPendapatan')) {
    new Chart(document.getElementById('grafikPendapatan'), {
        type:'line',
        data:{
            labels:labelTren,
            datasets:[{
                label:'Pendapatan',
                data:nilaiTren,
                borderColor:'#781e24',
                backgroundColor:'rgba(120,30,36,.10)',
                fill:true,
                tension:.35,
                pointRadius:3
            }]
        },
        options:{
            responsive:true,
            maintainAspectRatio:false,
            plugins:{
                legend:{display:false},
                tooltip:{
                    callbacks:{
                        label:c=>'Rp '+Number(c.raw).toLocaleString('id-ID')
                    }
                }
            },
            scales:{
                y:{
                    beginAtZero:true,
                    ticks:{
                        callback:v=>'Rp '+Number(v).toLocaleString('id-ID')
                    }
                }
            }
        }
    });
}

/* GRAFIK METODE PEMBAYARAN */

if(document.getElementById('grafikMetode')) {
    new Chart(document.getElementById('grafikMetode'), {
        type:'doughnut',
        data:{
            labels:labelMetode,
            datasets:[{
                data:nilaiMetode,
                backgroundColor:['#781e24','#bd7668','#d9ad97','#88716b','#e5d7cf'],
                borderColor:'#fff',
                borderWidth:3
            }]
        },
        options:{
            responsive:true,
            maintainAspectRatio:false,
            plugins:{
                legend:{position:'bottom'},
                tooltip:{
                    callbacks:{
                        label:c=>c.label+': Rp '+Number(c.raw).toLocaleString('id-ID')
                    }
                }
            }
        }
    });
}

/* GRAFIK JENIS PESANAN */

if(document.getElementById('grafikJenis')) {
    new Chart(document.getElementById('grafikJenis'), {
        type:'bar',
        data:{
            labels:labelJenis,
            datasets:[{
                data:nilaiJenis,
                backgroundColor:'#9d5a50',
                borderRadius:6
            }]
        },
        options:{
            responsive:true,
            maintainAspectRatio:false,
            indexAxis:'y',
            plugins:{legend:{display:false}},
            scales:{x:{beginAtZero:true}}
        }
    });
}

/* GRAFIK PENGELUARAN */

if(document.getElementById('grafikKategori')) {
    new Chart(document.getElementById('grafikKategori'), {
        type:'bar',
        data:{
            labels:labelKategori,
            datasets:[{
                data:nilaiKategori,
                backgroundColor:'#d5a18b',
                borderRadius:6
            }]
        },
        options:{
            responsive:true,
            maintainAspectRatio:false,
            indexAxis:'y',
            plugins:{
                legend:{display:false},
                tooltip:{
                    callbacks:{
                        label:c=>'Rp '+Number(c.raw).toLocaleString('id-ID')
                    }
                }
            },
            scales:{
                x:{
                    beginAtZero:true,
                    ticks:{
                        callback:v=>'Rp '+Number(v).toLocaleString('id-ID')
                    }
                }
            }
        }
    });
}

/* CETAK PDF */

function cetakPDF() {
    const tab = __laporanData.tab || "all";
    document.body.classList.add('print-'+tab);
    window.print();

    setTimeout(function(){
        document.body.classList.remove('print-'+tab);
    },1000);
}

/* EXPORT EXCEL */

async function exportExcel() {
    const tab = __laporanData.tab || "all";
    const mulai = __laporanData.mulaiIndo || "";
    const akhir = __laporanData.akhirIndo || "";

    const workbook = new ExcelJS.Workbook();
    workbook.creator='Sousrica';
    workbook.subject='Laporan operasional restoran';
    workbook.title='Laporan Sousrica - '+tab;
    workbook.created=new Date();

    const sheetNames={
        all:'Semua Laporan',
        overview:'Ikhtisar',
        transaksi:'Transaksi',
        pengeluaran:'Pengeluaran',
        persediaan:'Persediaan',
        keuangan:'Keuangan'
    };

    const ws=workbook.addWorksheet(sheetNames[tab]||'Laporan');
    ws.properties.defaultRowHeight=20;
    ws.mergeCells('A1:F1');
    ws.getCell('A1').value=('LAPORAN '+(sheetNames[tab]||'SOUSRICA')).toUpperCase();
    ws.getCell('A1').font={
        name:'Calibri',size:16,bold:true,color:{argb:'FFFFFFFF'}
    };
    ws.getCell('A1').alignment={vertical:'middle',horizontal:'left'};
    ws.getRow(1).height=30;
    ws.getRow(1).eachCell(cell=>{
        cell.fill={type:'pattern',pattern:'solid',fgColor:{argb:'FF781E24'}};
    });

    ws.mergeCells('A2:F2');
    ws.getCell('A2').value='Sousrica | Periode: '+mulai+' - '+akhir+' | Dicetak: '+new Date().toLocaleString('id-ID');
    ws.getCell('A2').font={name:'Calibri',size:10,italic:true,color:{argb:'FF665653'}};

    ws.mergeCells('A3:F3');
    ws.getCell('A3').value='Sumber: Sistem Informasi Manajemen Operasional Restoran Sousrica';
    ws.getCell('A3').font={name:'Calibri',size:9,color:{argb:'FF857773'}};
    ws.getRow(4).height=8;

    const map={
        transaksi:'tabelTransaksi',
        pengeluaran:'tabelPengeluaran',
        persediaan:'tabelPersediaan'
    };

    const table=map[tab]?document.getElementById(map[tab]):null;
    let headers=[],rows=[];

    if(table) {
        headers=[...table.querySelectorAll('thead th')].map(x=>x.innerText.trim());

        rows=[...table.querySelectorAll('tbody tr')]
            .filter(tr=>!tr.querySelector('.empty'))
            .map(tr=>[...tr.querySelectorAll('td')].map(td=>td.innerText.trim()));

        /* Konversi hanya kolom nominal uang */

        if(tab==='transaksi'||tab==='pengeluaran') {
            const kolomUang=headers.findIndex(h=>h.toLowerCase()==='total'||h.toLowerCase()==='jumlah');

            rows=rows.map(row=>{
                if(kolomUang>=0) {
                    row[kolomUang]=Number(
                        String(row[kolomUang])
                        .replace(/[^0-9,-]/g,'')
                        .replace(/\./g,'')
                        .replace(',','.')
                    )||0;
                }
                return row;
            });
        }
    }else if(tab==='keuangan') {
        headers=['Keterangan','Nilai'];
        rows=[
            ['Pemasukan transaksi paid',(__laporanData.pendapatan || 0)],
            ['Pengeluaran tercatat',(__laporanData.total_pengeluaran || 0)],
            ['Selisih periode',(__laporanData.selisih || 0)],
            ['Jumlah transaksi dibayar',(__laporanData.jumlah_transaksi || 0)]
        ];
    }else if(tab==='overview') {
        headers=['Ringkasan','Nilai'];
        rows=[
            ['Transaksi dibayar',(__laporanData.jumlah_transaksi || 0)],
            ['Pendapatan transaksi paid',(__laporanData.pendapatan || 0)],
            ['Pengeluaran tercatat',(__laporanData.total_pengeluaran || 0)],
            ['Selisih periode',(__laporanData.selisih || 0)],
            ['Bahan tercatat',(__laporanData.jumlah_bahan || 0)],
            ['Stok malam terisi',(__laporanData.stok_malam_terisi || 0)]
        ];
    }else {
        /* Semua laporan: ringkasan utama */

        headers=['Ringkasan','Nilai'];
        rows=[
            ['Transaksi dibayar',(__laporanData.jumlah_transaksi || 0)],
            ['Pendapatan transaksi paid',(__laporanData.pendapatan || 0)],
            ['Pengeluaran tercatat',(__laporanData.total_pengeluaran || 0)],
            ['Selisih periode',(__laporanData.selisih || 0)],
            ['Bahan tercatat',(__laporanData.jumlah_bahan || 0)],
            ['Stok malam terisi',(__laporanData.stok_malam_terisi || 0)]
        ];
    }

    const hr=ws.getRow(5);
    headers.forEach((header,i)=>{
        hr.getCell(i+1).value=header;
    });

    hr.height=25;
    hr.eachCell(cell=>{
        cell.font={name:'Calibri',size:10,bold:true,color:{argb:'FFFFFFFF'}};
        cell.fill={type:'pattern',pattern:'solid',fgColor:{argb:'FF781E24'}};
        cell.alignment={vertical:'middle',horizontal:'center',wrapText:true};
        cell.border={bottom:{style:'medium',color:{argb:'FF571319'}}};
    });

    rows.forEach((data,index)=>{
        const row=ws.addRow(data);
        row.height=22;

        row.eachCell(cell=>{
            cell.font={name:'Calibri',size:10,color:{argb:'FF302624'}};
            cell.alignment={vertical:'middle',wrapText:true};
            cell.border={bottom:{style:'thin',color:{argb:'FFEADFDA'}}};

            if(index%2===1) {
                cell.fill={type:'pattern',pattern:'solid',fgColor:{argb:'FFFFF9F7'}};
            }
        });
    });

    /* TOTAL TRANSAKSI / PENGELUARAN */

    if((tab==='transaksi'||tab==='pengeluaran')&&rows.length>0) {
        const totalRow=ws.addRow([]);
        totalRow.getCell(1).value='TOTAL';

        totalRow.getCell(headers.length).value={
            formula:'SUM('+ws.getColumn(headers.length).letter+'6:'+ws.getColumn(headers.length).letter+(5+rows.length)+')'
        };

        totalRow.eachCell(cell=>{
            cell.font={name:'Calibri',size:10,bold:true,color:{argb:'FF781E24'}};
            cell.fill={type:'pattern',pattern:'solid',fgColor:{argb:'FFF8EEEB'}};
            cell.border={top:{style:'medium',color:{argb:'FF781E24'}}};
        });

        totalRow.getCell(headers.length).numFmt='"Rp" #,##0';
    }

    /* FORMAT NOMINAL UANG SECARA SPESIFIK */

    if(tab==='transaksi'||tab==='pengeluaran') {
        const kolomUang=headers.findIndex(h=>{
            const t=h.toLowerCase();
            return t==='total'||t==='jumlah';
        });

        if(kolomUang>=0) {
            for(let r=6;r<=5+rows.length;r++) {
                ws.getCell(r,kolomUang+1).numFmt='"Rp" #,##0;[Red]-"Rp" #,##0';
            }
        }
    }

    if(tab==='keuangan'||tab==='overview'||tab==='all') {
        for(let r=6;r<=ws.rowCount;r++) {
            const keterangan=String(ws.getCell(r,1).value||'').toLowerCase();

            if(
                keterangan.includes('pendapatan')||
                keterangan.includes('pengeluaran')||
                keterangan.includes('selisih')
            ) {
                ws.getCell(r,2).numFmt='"Rp" #,##0;[Red]-"Rp" #,##0';
            }
        }
    }

    /* Lebar kolom */

    ws.columns.forEach((col,i)=>{
        let max=String(headers[i]||'').length;

        rows.forEach(row=>{
            max=Math.max(max,String(row[i]??'').length);
        });

        col.width=Math.min(Math.max(max+3,14),38);
    });

    ws.autoFilter={
        from:{row:5,column:1},
        to:{row:5,column:Math.max(headers.length,1)}
    };

    ws.pageSetup={
        orientation:'landscape',
        paperSize:9,
        fitToPage:true,
        fitToWidth:1,
        fitToHeight:0
    };

    ws.headerFooter={
        oddFooter:'&LSousrica - Laporan Operasional&C&Halaman &P dari &N&RInternal'
    };

    try {
        const buffer=await workbook.xlsx.writeBuffer();

        const blob=new Blob([buffer],{
            type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        });

        const url=URL.createObjectURL(blob);
        const link=document.createElement('a');

        link.href=url;
        link.download='Sousrica-Laporan-'+tab+'-'+(__laporanData.mulai || "")+'-'+(__laporanData.akhir || "")+'.xlsx';

        document.body.appendChild(link);
        link.click();
        link.remove();

        setTimeout(()=>URL.revokeObjectURL(url),1500);

    }catch(error) {
        console.error(error);
        alert('Ekspor Excel gagal. Periksa koneksi internet lalu coba kembali.');
    }
}
