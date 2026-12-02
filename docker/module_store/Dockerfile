FROM python:3.12-slim
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY app.py /app/app.py
COPY store_db.py /app/store_db.py
COPY seeder_tool.py /app/seeder_tool.py
COPY seeder /app/seeder
EXPOSE 8091
CMD ["gunicorn", "-w", "2", "-b", "0.0.0.0:8091", "app:app"]
