# TanyaGuru prediction API

The early-warning model of the Pembelajaran Mesin course (Kelompok 01, Tugas 04-05): Tuned SVC (RBF) in one
scikit-learn pipeline, served with the course's own FastAPI code (`api.py`, `inference.py`, unchanged).
SHA-256 of `model_final.joblib`: e40b7255f3b00b19febfbf420ba44efc1ca742f69016146eadd8f982132951af.

- Runs as container `tanya-ml` on the internal `tanya` network only (no port, no internet); TanyaGuru calls
  `POST /predict_batch` and `POST /predict` (`ML_API_URL=http://172.30.3.12:8000`).
- Input is grades only: no names, NIS or NISN. The model holds support vectors derived from the anonymised
  training grades, so the file stays out of public places.
- The nightly run is `php artisan tanya:predict-risk` from the `tanya-scheduler` container (01:00).
