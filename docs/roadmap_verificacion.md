# Roadmap: comprobar los indicadores sin esperar prácticos

No hay prácticos hasta marzo de 2027, y lo nuevo de la app (lo que registra
y lo que manda al servidor) no lo ha usado ningún alumno. La forma de
saber que funciona es una prueba de punta a punta: la app real (MainWindow
y los módulos de verdad, sin pantalla) con un servidor falso, haciendo lo
que haría un alumno; lo que la app deja para subir pasa tal cual por las
reglas del backend (PHP) y se revisa el resultado.

Reglas:
- La app es la de verdad; lo único falso es la red (el estado del servidor
  y la subida). Un paciente real del simulador como fixture
  (`tests/fixtures/`).
- La prueba tiene que fallar sin el arreglo que comprueba (se corre una vez
  sin él).
- Nunca escribir en la cola del registro de la app de desarrollo: con
  `LABSIM_DATA_DIR` (conftest.py) la cola va a una carpeta temporal.

## Hecho

- [x] Ficha del paciente (`tests/test_e2e_ficha.py`, 2026-11-27): encontró
  que el "se mostró" de la ficha nunca llegaba, y que los tests escribían en
  la cola de la app de desarrollo.

## Pendiente, en orden

- [ ] **Verdad del ABR:** registrar curvas en el ABR real, que el informe
  suba con su verdad aparte (`report_job()['verdad']`), que el backend la
  guarde en `report_verdad` sin devolverla en `my_report.php`, y que el
  marcaje y el umbral salgan con ella. Con el backend local (podman) para la
  subida.
- [ ] **Verdad del VEMP:** lo mismo (`osce_verdad`).
- [ ] **Otoscopía, diapasones e impedanciometría:** la explicación por el
  botón y por el chat, la tracción, el Rinne con la pregunta después de
  retirar, los reflejos con el tope.
- [ ] **Audiometría:** una audiometría completa con el teclado (tonos
  mantenidos, 2 de 3, enmascaramiento), contra T00-T05.
- [ ] **Entrevista:** un chat con el paciente simulado (sin IA: respuestas
  fijas) contra los temas.
- [ ] Correr la suite con pytest (TODO 79): hoy no está instalado en el
  entorno `labsim`.
