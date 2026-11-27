"""
Cola local de logs de acciones del alumno.

Reemplaza el approach anterior de "imprimir/streamear cada acción" (lo que
colgaba la app: cada evento esperaba una respuesta de red antes de seguir).
Ahora `LocalLogQueue.push()` solo escribe en un sqlite local -- siempre
rápido, nunca toca la red -- y `LogUploaderThread` sube lo acumulado en
lotes cada cierto tiempo, en un hilo aparte del hilo de la UI.
"""
import json
import os
import sqlite3
import threading
from datetime import datetime
from pathlib import Path

import requests

from core import hilos


class LocalLogQueue:
    def __init__(self, db_path):
        self._db_path = Path(db_path)
        self._db_path.parent.mkdir(parents=True, exist_ok=True)
        # Quién está logueado: cada evento lleva su dueño. En un equipo
        # compartido sin red, lo que dejó un alumno lo subía la sesión del
        # siguiente y quedaba a nombre de él (ver set_usuario).
        self._usuario = None
        try:
            self._init_db()
        except sqlite3.DatabaseError as exc:
            # Un corte de luz puede dejar el archivo roto: sin esto la app
            # no abría (se importa al arrancar). Se aparta y se empieza otro.
            print(f"log_queue: {self._db_path.name} dañado ({exc}), se aparta")
            for sufijo in ("", "-wal", "-shm"):
                viejo = Path(str(self._db_path) + sufijo)
                if viejo.exists():
                    try:
                        os.replace(viejo, Path(str(viejo) + ".danado"))
                    except OSError:
                        pass
            self._init_db()

    def set_usuario(self, usuario) -> None:
        """Id del usuario logueado (None al cerrar sesión)."""
        self._usuario = None if usuario is None else str(usuario)

    def _connect(self) -> sqlite3.Connection:
        conn = sqlite3.connect(self._db_path, timeout=5)
        conn.execute("PRAGMA journal_mode=WAL")
        return conn

    def _init_db(self) -> None:
        with self._connect() as conn:
            conn.execute(
                """
                CREATE TABLE IF NOT EXISTS pending_logs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ts TEXT NOT NULL,
                    action TEXT NOT NULL,
                    payload TEXT
                )
                """
            )
            columnas = [r[1] for r in conn.execute("PRAGMA table_info(pending_logs)")]
            if "user_id" not in columnas:
                conn.execute("ALTER TABLE pending_logs ADD COLUMN user_id TEXT")

    def push(self, action: str, payload: dict | None = None) -> None:
        """Encola un evento. Escritura local, no bloquea por red.

        El invitado no encola nada: sus eventos quedarían sin dueño y el
        próximo alumno que entre los subiría a su nombre (pop_batch incluye
        los de user_id NULL)."""
        from core import invitado
        if invitado.activo:
            return
        # con milisegundos: la duración de un estímulo (1 a 2 s) no se mide
        # con segundos enteros
        ts = datetime.now().strftime("%Y-%m-%d %H:%M:%S.%f")[:-3]
        try:
            with self._connect() as conn:
                conn.execute(
                    "INSERT INTO pending_logs (ts, action, payload, user_id) VALUES (?, ?, ?, ?)",
                    (ts, action,
                     json.dumps(payload, ensure_ascii=False) if payload is not None else None,
                     self._usuario),
                )
        except sqlite3.Error as exc:
            # Se llama desde los slots de los módulos: un disco lleno no
            # puede cortar lo que estaba haciendo el alumno.
            print(f"log_queue: no se pudo encolar {action}: {exc}")

    def pop_batch(self, limit: int = 200, usuario=None) -> list[dict]:
        """Los más viejos de `usuario` (más los sin dueño, de antes de que
        los eventos lo llevaran). None = de cualquiera."""
        with self._connect() as conn:
            if usuario is None:
                rows = conn.execute(
                    "SELECT id, ts, action, payload FROM pending_logs ORDER BY id LIMIT ?",
                    (limit,),
                ).fetchall()
            else:
                rows = conn.execute(
                    "SELECT id, ts, action, payload FROM pending_logs "
                    "WHERE user_id = ? OR user_id IS NULL ORDER BY id LIMIT ?",
                    (str(usuario), limit),
                ).fetchall()
        return [
            {"id": r[0], "ts": r[1], "action": r[2], "payload": json.loads(r[3]) if r[3] else None}
            for r in rows
        ]

    def delete_ids(self, ids: list[int]) -> None:
        if not ids:
            return
        with self._connect() as conn:
            conn.executemany("DELETE FROM pending_logs WHERE id = ?", [(i,) for i in ids])

    def pending_count(self) -> int:
        with self._connect() as conn:
            return conn.execute("SELECT COUNT(*) FROM pending_logs").fetchone()[0]


_SHARED_QUEUE: "LocalLogQueue | None" = None


def get_log_queue() -> "LocalLogQueue":
    """Cola local compartida (singleton). Usada por los módulos de
    interacción (Audiometer.py, Z.py) para no depender de un import
    circular contra main.py -- apunta al mismo sqlite que main.py."""
    global _SHARED_QUEUE
    if _SHARED_QUEUE is None:
        # Con LABSIM_DATA_DIR (los tests, la verificación del bundle) la cola
        # va ahí: si no, los tests escribían en la cola del repo, la de la
        # app de desarrollo, y lo subía a prod la siguiente sesión con la
        # cuenta de quien la abriera (2026-11-27). Sin la variable (los
        # equipos del laboratorio) sigue en resources/local_cache, que el
        # actualizador conserva.
        propia = os.environ.get("LABSIM_DATA_DIR", "").strip()
        if propia:
            ruta = Path(propia) / 'logs.db'
        else:
            ruta = Path(__file__).resolve().parents[2] / 'resources' / 'local_cache' / 'logs.db'
        _SHARED_QUEUE = LocalLogQueue(ruta)
    return _SHARED_QUEUE


# Las acciones del alumno se juntan en la cola local (sqlite) y suben cada
# 5 min, o al tiro con ahora() en un evento importante (iniciar sesión,
# atender, cerrar la atención, salir): el docente no las mira en vivo.
INTERVALO_S = 300


class LogUploaderThread(hilos.Ciclo):
    """
    Sube los logs acumulados en lotes (nunca streaming). Si el POST falla
    (sin internet, backend caído) los eventos quedan en la cola local y se
    reintentan en el siguiente ciclo -- no se pierden. Hilo de Python, no
    QThread (ver core/hilos.py).
    """

    def __init__(self, queue: LocalLogQueue, client, interval_s: int = INTERVALO_S, batch_size: int = 200):
        super().__init__(interval_s, "LogUploaderThread")
        self._queue = queue
        self._client = client
        self._batch_size = batch_size
        # Solo lo de quien tiene el token (ver LocalLogQueue.set_usuario).
        self._usuario = (getattr(client, "user", None) or {}).get("id")
        # flush_now() (hilo de la ventana) y run() sacaban el mismo lote a
        # la vez y lo subían dos veces, por la misma conexión.
        self._lock = threading.Lock()

    def paso(self) -> None:
        self._flush_once()

    def flush_now(self) -> None:
        """Fuerza una subida inmediata (bloqueante) fuera del ciclo normal.
        Se usa en logout: sin esto el evento de logout queda en la cola
        local hasta el proximo login, porque el hilo se detiene despues."""
        self._flush_once()

    def _flush_once(self) -> None:
        with self._lock:
            try:
                batch = self._queue.pop_batch(self._batch_size, self._usuario)
                if not batch:
                    return
                entries = [{"ts": e["ts"], "action": e["action"], "payload": e["payload"]}
                           for e in batch]
                try:
                    self._client.post_logs_batch(entries)
                except requests.RequestException:
                    return   # quedan en la cola: el próximo ciclo
                self._queue.delete_ids([e["id"] for e in batch])
            except sqlite3.Error as exc:
                print(f"log_queue: no se pudo leer la cola: {exc}")
