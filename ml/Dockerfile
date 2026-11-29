# TanyaGuru prediction API (22 Nov 2026): FastAPI + the course's Tuned SVC model, internal network only.
FROM python:3.12.12-slim
COPY ml/requirements.txt /tmp/requirements.txt
RUN pip install --no-cache-dir -r /tmp/requirements.txt && useradd -M -u 1000 app
COPY ml/api.py ml/inference.py ml/model_final.joblib ml/model_metadata.json /app/
WORKDIR /app
USER app
EXPOSE 8000
CMD ["uvicorn", "api:app", "--host", "0.0.0.0", "--port", "8000", "--no-access-log"]
