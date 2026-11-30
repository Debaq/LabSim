# Pruebas de carga y de frío contra prod

## Prueba de carga (`carga.py`)

Simula 200 alumnos con la cuenta `demo_curso_1`, porque el login de Moodle no se automatiza. Corre en unos 6 minutos y tiene tres fases:

1. **Inicio:** 200 alumnos abren la app en 10 s.
2. **Práctico, 3 minutos:**
   - Cada alumno sincroniza, sube 150 logs y mira su bandeja cada ~60 s. Los logs van 5 veces más seguido que en la app real.
   - El docente abre el dashboard y Avance cada 20 s.
3. **Estrés:** peticiones seguidas con 10, 25, 50, 100 y 200 a la vez, 20 s cada escalón.

Si fallan más del 10 % de las peticiones de una fase, la prueba se corta.

No prueba subir informes, las acciones de atención ni el chat con IA.

### Pasos

```
python3 scripts/carga/preparar.py /tmp/carga          # token nuevo y SQL de alta/limpieza
python3 scripts/consola.py script /tmp/carga/token_crear.sql
LABSIM_ADMIN_PASS=... python3 -u scripts/carga/carga.py /tmp/carga
python3 scripts/consola.py script /tmp/carga/limpiar.sql   # SIEMPRE: borra logs de prueba y el token
```

La limpieza no es opcional: los logs de prueba quedan en `action_logs` con la acción `prueba_carga`. Antes de correrla, la cuenta demo arrastra ~90 mil registros.

### Resultados del 2026-11-30, antes de `SesionesAlumno`

- **Inicio y práctico:** 100 % OK, mediana de 0,2 a 0,5 s.
- **Estrés:** se cortó con 50 a la vez (21 % de los tiempos de espera vencidos). `my_attendances` releía todo el historial del alumno en cada visita.
- **Capacidad del hosting:** atiende entre 10 y 25 peticiones a la vez.

## Frío (`frio.sh`)

Espera 20 minutos sin uso y mide el panel. Las páginas lentas dejan su desglose por etapa en `data/tiempos_lentos.log`:

```
python3 scripts/consola.py leer tiempos_lentos.log
```
