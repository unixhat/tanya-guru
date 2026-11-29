"""Inferensi peringatan dini siswa berisiko, sekolah mitra penelitian (Tugas 05 Kelompok 01)."""
import json, os
import joblib, numpy as np, pandas as pd

BASE = os.path.dirname(os.path.abspath(__file__))
MODEL = joblib.load(os.path.join(BASE, "model_final.joblib"))
META = json.load(open(os.path.join(BASE, "model_metadata.json"), encoding="utf-8"))
KOLOM = META["kolom_input"]
MAPEL = [k for k in KOLOM if k.startswith("mapel_")]
AMBANG, (ZONA_BAWAH, ZONA_ATAS) = META["optimal_threshold"], META["zona_abu_abu"]
NAMA_MAPEL = {"mapel_pai": "PAI", "mapel_pkn": "PKn", "mapel_bind": "B. Indonesia", "mapel_mtk": "Matematika",
              "mapel_ipa": "IPA", "mapel_ips": "IPS", "mapel_bing": "B. Inggris", "mapel_pjok": "PJOK",
              "mapel_inf": "Informatika", "mapel_seni": "Seni", "mapel_bjawa": "B. Jawa", "mapel_barab": "B. Arab",
              "mapel_nu": "Ke-NU-an"}
RUMPUN = {"eksakta": ["mapel_mtk", "mapel_ipa", "mapel_inf"], "sosial": ["mapel_ips", "mapel_pkn"],
          "bahasa": ["mapel_bind", "mapel_bing", "mapel_bjawa", "mapel_barab"], "agama": ["mapel_pai", "mapel_nu"],
          "lainnya": ["mapel_pjok", "mapel_seni"]}
RENTANG = META["rentang_latih_mapel"]   # [min, max] tiap mapel di data latih


def siapkan(data):
    """dict / list of dict / DataFrame berisi nilai mentah -> DataFrame dengan 16 kolom pipeline."""
    df = pd.DataFrame([data] if isinstance(data, dict) else data)
    for k in KOLOM:
        if k not in df:
            df[k] = np.nan
    df = df[KOLOM].copy()
    df["rombel"] = df["rombel"].astype("string")
    return df


def rekomendasi(prob, nilai):
    terendah = [NAMA_MAPEL[m] for m in nilai[MAPEL].astype(float).dropna().sort_values().index[:3]]
    fokus = ", ".join(terendah)
    if prob >= ZONA_ATAS:
        return "Berisiko", f"Prioritas pendampingan: wali kelas dan guru BK menyusun rencana belajar sejak awal tahun ajaran; fokus mapel {fokus}.", terendah
    if prob >= AMBANG:
        return "Berisiko (zona abu-abu)", f"Ditandai berisiko, tetapi dekat ambang: wali kelas mengonfirmasi dulu sebelum pendampingan; cek mapel {fokus}.", terendah
    if prob >= ZONA_BAWAH:
        return "Aman (zona abu-abu)", f"Belum ditandai, tetapi dekat ambang: wali kelas meninjau manual; pantau mapel {fokus}.", terendah
    return "Aman", "Pemantauan rutin oleh wali kelas; tidak perlu pendampingan khusus.", terendah


def prediksi_risiko(data):
    """Kembalikan list hasil per siswa: probabilitas, label pada ambang 0,20, zona, rekomendasi konseling."""
    df = siapkan(data)
    prob = MODEL.predict_proba(df)[:, 1]
    hasil = []
    for p, (_, baris) in zip(prob, df.iterrows()):
        status, saran, terendah = rekomendasi(float(p), baris)
        berisiko, tinjau = int(p >= AMBANG), bool(ZONA_BAWAH <= p < ZONA_ATAS)
        v = baris[MAPEL].astype(float)
        rendah = [NAMA_MAPEL[m] for m in MAPEL if pd.notna(v[m]) and v[m] < RENTANG[m][0]]
        tinggi = [NAMA_MAPEL[m] for m in MAPEL if pd.notna(v[m]) and v[m] > RENTANG[m][1]]
        if rendah and not berisiko:   # guard: SVC RBF tidak andal di bawah semua contoh latih -> jangan lolos sebagai aman
            berisiko, tinjau, status = 1, True, "Berisiko (di luar rentang data latih)"
            saran = (f"Nilai {', '.join(rendah)} di bawah rentang data latih, sehingga probabilitas 'aman' dari model tidak dapat "
                     "diandalkan. Ditandai berisiko dan wajib ditinjau wali kelas bersama guru BK.")
        elif rendah:
            saran += f" Catatan: nilai {', '.join(rendah)} di bawah rentang data latih."
        hasil.append({"probabilitas_berisiko": round(float(p), 4), "berisiko": berisiko, "status": status,
                      "perlu_tinjauan_manual": tinjau, "rekomendasi": saran, "mapel_terendah": terendah, "ambang": AMBANG,
                      "di_luar_rentang": [f"{n} (rendah)" for n in rendah] + [f"{n} (tinggi)" for n in tinggi]})
    return hasil


def tandai_kuota(data, q=None):
    """Mode tahunan satu angkatan: tandai q (default 25%) siswa dengan probabilitas tertinggi per tingkat."""
    q = META["aturan_kuota"]["q"] if q is None else q
    df = siapkan(data)
    prob = MODEL.predict_proba(df)[:, 1]
    tanda = np.zeros(len(df), dtype=int)
    for t in df["tingkat"].unique():
        idx = np.where(df["tingkat"].values == t)[0]
        tanda[idx[np.argsort(-prob[idx])[:int(round(q * len(idx)))]]] = 1
    return prob, tanda


_EXPLAINER = None


def jelaskan(data, nsamples=300):
    """SHAP lokal (KernelExplainer, background tersimpan) untuk satu siswa: per fitur dan per rumpun mapel."""
    global _EXPLAINER
    import shap
    pra, clf = MODEL.named_steps["pra"], MODEL.named_steps["clf"]
    if _EXPLAINER is None:
        latar = joblib.load(os.path.join(BASE, "shap_background.joblib"))
        _EXPLAINER = shap.KernelExplainer(lambda d: clf.predict_proba(d)[:, 1], latar)
    df = siapkan(data).iloc[[0]]
    nama = [n.split("__", 1)[-1] for n in pra.get_feature_names_out()]
    nilai = np.ravel(_EXPLAINER.shap_values(pra.transform(df), nsamples=nsamples, silent=True))
    tabel = pd.DataFrame({"fitur": nama, "shap": nilai})
    tabel["fitur"] = [("rombel" if f.startswith("rombel_") else f) for f in tabel["fitur"]]
    tabel = tabel.groupby("fitur", as_index=False)["shap"].sum()
    asli = df.iloc[0]
    tabel["nilai_input"] = [asli[f] if f in asli.index else None for f in tabel["fitur"]]
    tabel["fitur"] = [NAMA_MAPEL.get(f, f) for f in tabel["fitur"]]
    tabel = tabel.reindex(tabel["shap"].abs().sort_values(ascending=False).index).reset_index(drop=True)
    grup = {"rumpun " + r: float(sum(nilai[nama.index(m)] for m in ms)) for r, ms in RUMPUN.items()}
    grup.update({"tingkat": float(nilai[nama.index("tingkat")]), "kuartil_bawah_t": float(nilai[nama.index("kuartil_bawah_t")]),
                 "rombel": float(sum(v for n, v in zip(nama, nilai) if n.startswith("rombel_")))})
    rumpun = pd.Series(grup, name="shap").sort_values(key=abs, ascending=False).round(4).to_frame()
    return tabel, rumpun, float(_EXPLAINER.expected_value)
