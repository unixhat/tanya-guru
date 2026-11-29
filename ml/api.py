"""REST API peringatan dini siswa berisiko (Tugas 05 Kelompok 01). Jalankan: uvicorn api:app --port 8000"""
import time
from typing import List, Optional

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, ConfigDict, Field, model_validator

import inference as inf

Nilai = Optional[float]


class ItemSchema(BaseModel):
    model_config = ConfigDict(extra="forbid")
    tingkat: int = Field(..., ge=7, le=8, description="Tingkat kelas pada tahun t (7 atau 8)")
    rombel: str = Field(..., pattern="^[A-Z]$", description="Rombongan belajar, satu huruf")
    kuartil_bawah_t: int = Field(..., ge=0, le=1, description="1 jika rata-rata ganjil tahun t di 25% terbawah angkatan")
    mapel_pai: Nilai = Field(None, ge=0, le=100)
    mapel_pkn: Nilai = Field(None, ge=0, le=100)
    mapel_bind: Nilai = Field(None, ge=0, le=100)
    mapel_mtk: Nilai = Field(None, ge=0, le=100)
    mapel_ipa: Nilai = Field(None, ge=0, le=100)
    mapel_ips: Nilai = Field(None, ge=0, le=100)
    mapel_bing: Nilai = Field(None, ge=0, le=100)
    mapel_pjok: Nilai = Field(None, ge=0, le=100)
    mapel_inf: Nilai = Field(None, ge=0, le=100)
    mapel_seni: Nilai = Field(None, ge=0, le=100)
    mapel_bjawa: Nilai = Field(None, ge=0, le=100)
    mapel_barab: Nilai = Field(None, ge=0, le=100)
    mapel_nu: Nilai = Field(None, ge=0, le=100)

    @model_validator(mode="after")
    def cukup_nilai(self):
        terisi = sum(getattr(self, m) is not None for m in inf.MAPEL)
        if terisi < inf.META["rentang_valid"]["mapel_minimal_terisi"]:
            raise ValueError(f"minimal 7 dari 13 nilai mapel harus terisi, baru {terisi}")
        return self


class HasilPrediksi(BaseModel):
    probabilitas_berisiko: float
    berisiko: int
    status: str
    perlu_tinjauan_manual: bool
    rekomendasi: str
    mapel_terendah: List[str]
    di_luar_rentang: List[str]
    ambang: float
    latensi_ms: float


app = FastAPI(title="API Peringatan Dini Siswa Berisiko - sekolah mitra penelitian", version="1.0")


@app.get("/health")
def health():
    return {"status": "ok", "model": inf.META["model_name"], "ambang": inf.AMBANG}


@app.post("/predict", response_model=HasilPrediksi)
def predict(item: ItemSchema):
    t0 = time.perf_counter()
    try:
        hasil = inf.prediksi_risiko(item.model_dump())[0]
    except Exception as e:  # kegagalan model dikembalikan sebagai JSON, server tetap hidup
        raise HTTPException(status_code=500, detail=f"inferensi gagal: {type(e).__name__}")
    return {**hasil, "latensi_ms": round((time.perf_counter() - t0) * 1000, 2)}


@app.post("/predict_batch")
def predict_batch(items: List[ItemSchema]):
    if not items:
        raise HTTPException(status_code=422, detail="daftar siswa kosong")
    prob, tanda = inf.tandai_kuota([i.model_dump() for i in items])
    return {"jumlah_siswa": len(items), "jumlah_ditandai": int(tanda.sum()), "aturan": "kuota 25% per tingkat",
            "hasil": [{"urutan": n, "probabilitas_berisiko": round(float(p), 4), "ditandai": int(t)}
                      for n, (p, t) in enumerate(zip(prob, tanda))]}
