#!/usr/bin/env python3
"""Token nuevo para la prueba de carga (cuenta demo_curso_1, user_id 19) y los
SQL para crearlo y para limpiar después (logs 'prueba_carga' + el token).
Los archivos quedan en DIR con permisos 600: el token da acceso a la cuenta."""
import os
import secrets
import sys

d = sys.argv[1]
os.makedirs(d, exist_ok=True)
os.umask(0o077)
t = secrets.token_hex(32)
uid = int(sys.argv[2]) if len(sys.argv) > 2 else 19
open(f"{d}/token.txt", "w").write(t)
open(f"{d}/token_crear.sql", "w").write(f"INSERT INTO tokens (token, user_id) VALUES ('{t}', {uid});\n")
open(f"{d}/limpiar.sql", "w").write(f"DELETE FROM action_logs WHERE user_id = {uid} AND action = 'prueba_carga';\nDELETE FROM tokens WHERE token = '{t}';\n")
print(f"listo en {d}: token.txt, token_crear.sql, limpiar.sql")
