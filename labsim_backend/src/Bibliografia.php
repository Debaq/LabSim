<?php

declare(strict_types=1);

require_once __DIR__ . '/AbrReferences.php';
require_once __DIR__ . '/EcochgReferences.php';
require_once __DIR__ . '/CentralReferences.php';
require_once __DIR__ . '/CaseProfile.php';
require_once __DIR__ . '/BibliografiaPatologias.php';

/**
 * Toda la bibliografía de LabSim en un solo lugar, ordenada por examen, y
 * a qué número o comportamiento de la app corresponde cada cita.
 *
 * Se muestra en admin/bibliografia.php, solo al docente: el alumno lee un
 * examen, no una tabla normativa (ver AbrReferences).
 *
 * Las fichas del ABR y del ECochG NO se copian acá: siguen viviendo en
 * AbrReferences y EcochgReferences, que es donde las usa el resto del
 * backend. Acá se agrega lo que les faltaba --a qué corresponde cada una--
 * y las fuentes que estaban sueltas en comentarios del código (tamizaje
 * neonatal, normas, las del generador del ABR que no están en la planilla).
 *
 * Regla para agregar una cita: va con su ficha (cita, n, protocolo,
 * enlace) y con 'usa', la lista de lo que respalda en la app. Una cita que
 * no se pudo confirmar va con 'verificada' => false y la nota dice qué
 * falta; no se completa de memoria.
 */
final class Bibliografia
{
    /** Secciones en el orden en que se muestran. */
    public const SECCIONES = [
        'abr' => [
            'titulo' => 'ABR (potenciales de tronco)',
            'resumen' => 'Latencias y amplitudes normales por población, la función latencia-intensidad, el efecto de la tasa, la polaridad, el estímulo y la vía ósea. Las F son las 27 fuentes de la planilla de referencia; las A son las que usa el generador y no están en la planilla.',
        ],
        'ecochg' => [
            'titulo' => 'Electrococleografía',
            'resumen' => 'Límites de la razón PS/PA por electrodo, razón de áreas, separación entre polaridades y cuántos Ménière dan un ECochG normal.',
        ],
        'central' => [
            'titulo' => 'Latencia media y tardía (MLR, CAEP, P300, MMN)',
            'resumen' => 'Latencias normales por edad (P1, P300), MLR del adulto, MMN, cuántos estímulos hacen falta, el criterio del efecto electrodo y qué respalda cada cuadro central del generador.',
        ],
        'tamizaje' => [
            'titulo' => 'Tamizaje auditivo neonatal',
            'resumen' => 'Probabilidad de que un recién nacido pase TEOAE o AABR según las horas de vida, e indicadores de riesgo del paciente neonato.',
        ],
        'acumetria' => [
            'titulo' => 'Acumetría (Rinne y Weber)',
            'resumen' => 'Cómo funcionan los diapasones, qué resultado se espera según el tipo de pérdida y de dónde salen los umbrales del Rinne y el Weber automáticos del caso (que se calibran en Normativas).',
        ],
        'impedanciometria' => [
            'titulo' => 'Impedanciometría (reflejos, decay y función tubaria)',
            'resumen' => 'La forma de la curva del reflejo (ON, OFF, ON-OFF), el decay del reflejo y las pruebas de función tubaria con membrana íntegra y perforada. La forma de la curva y el decay son datos distintos: la forma la elige el docente y el decay sale del perfil (componente retrococlear). No se encontró una fuente para el reflejo OFF solo (sin ON): está descrito como variante parcial del ON-OFF.',
        ],
        'normas' => [
            'titulo' => 'Normas y clasificaciones',
            'resumen' => 'Normas y convenciones que usan el generador de casos, la ficha y el PDF: umbral esperable por edad, grado de hipoacusia, símbolos del audiograma.',
        ],
    ];

    /**
     * A qué corresponde cada fuente de la planilla ABR, más allá del set de
     * fábrica y de los sets publicados (eso se arma solo, ver usosAbr).
     * Sale de los comentarios del generador (src/abr/ABR_generator.py) y
     * de la ficha PDF.
     */
    public const USO_ABR = [
        'F01' => ['Polaridad de referencia: el normativo está medido en rarefacción, y las otras polaridades se expresan contra ella.'],
        'F09' => ['Ficha PDF del docente: caída del 10% de amplitud en el adulto mayor.'],
        'F10' => ['Polaridad: la rarefacción adelanta la onda I; en III y V no hay diferencia consistente.'],
        'F11' => ['Primera infancia (1-3 años): la onda V es la última en madurar; la población se interpola entre neonato y niño.'],
        'F13' => ['Tasa de estimulación: cuánto se alarga cada onda de 10 a 90/s (I 8%, III 11%, V 14%).'],
        'F18' => [
            'Vía ósea: el vibrador no entrega más de ~50 dB nHL (tope del equipo en la app).',
            'Vía ósea: los interpicos solo se publican cuando la onda I se ve, que es la excepción.',
        ],
        'F22' => ['Función latencia-intensidad: contraste de la serie de Hood (90 a 10 dB); cuánto se corre cada onda al bajar el nivel.'],
        'F23' => ['Tone burst: a 80 dB HL solo se identifica la onda V; la onda I del burst grave casi no existe.'],
        'F24' => ['Chirp contra click en los mismos sujetos. No publica anchos de onda: el afinamiento del chirp es derivado.'],
        'F26' => ['Función latencia-intensidad: forma de la curva (tramos sobre y bajo 50 dB) y desplazamiento de la onda I contra la V.'],
        'F27' => ['Polaridad: caída de amplitud de las ondas I y III al pasar a condensación.'],
    ];

    /** Fuentes del generador del ABR que no están en la planilla. */
    public const ABR_COMPLEMENTARIAS = [
        'A01' => [
            'cita' => 'Elberling C, Don M. Quality estimation of averaged auditory brainstem responses. Scand Audiol. 1984;13(3):187-197. doi:10.3109/01050398409043059.',
            'n' => 'Método',
            'protocolo' => 'Estimación de la relación señal/ruido del promedio (FSP) durante el registro.',
            'enlace' => 'https://doi.org/10.3109/01050398409043059',
            'usa' => [
                'FSP: cómo se calcula el valor esperado y con qué estadístico F se sortea el observado.',
                'Criterio de respuesta presente (FSP 3,1) y ruido del paciente que se despeja de los barridos del caso.',
            ],
        ],
        'A02' => [
            'cita' => 'Beattie RC. Normative wave V latency-intensity functions using the EARTONE 3A insert earphone and the Radioear B-71 bone vibrator. Scand Audiol. 1998;27(2):120-126.',
            'n' => 'Adultos normoyentes',
            'protocolo' => 'Vibrador óseo Radioear B-71.',
            'enlace' => 'Sin enlace',
            'verificada' => false,
            'nota' => 'En el código figura como "Beattie 1998 (Scand Audiol 27:120-6, B-71)". No se encontró el artículo en línea: el título está sin confirmar.',
            'usa' => ['Vía ósea: corrección de latencia por nivel (+0,3 ms a 40 dB, +0,4 a 30, +0,5 a 20, +0,8 a 10; nada desde 55).'],
        ],
        'A03' => [
            'cita' => 'Cobb KM, Stuart A. Neonate auditory brainstem responses to CE-Chirp and CE-Chirp octave band stimuli I: versus click and tone burst stimuli. Ear Hear. 2016;37(6):710-723. doi:10.1097/AUD.0000000000000343. II: versus adult auditory brainstem responses. Ear Hear. 2016;37(6):724-743. doi:10.1097/AUD.0000000000000344.',
            'n' => '168 neonatos sanos y 20 adultos jóvenes normoyentes',
            'protocolo' => 'CE-Chirp por vía aérea y ósea, y CE-Chirp por octavas; comparación con click y tone burst.',
            'enlace' => 'https://doi.org/10.1097/AUD.0000000000000344',
            'nota' => 'Con CE-Chirp, no con click. Los ~15 dB de diferencia ósea-aérea del adulto NO salen de aquí (en Cobb y Stuart 2016, J Speech Lang Hear Res 59:853-9, con CE-Chirp, son 4 dB): salen de Stuart y cols. 1993 (A07).',
            'usa' => [
                'Vía ósea del lactante: le sale más rápida que la aérea, al revés que en el adulto (II: onda V ósea más corta en el lactante a 15 y 45 dB nHL).',
            ],
        ],
        'A04' => [
            'cita' => 'Yang EY, Rupert AL, Moushegian G. A developmental study of bone conduction auditory brain stem response in infants. Ear Hear. 1987;8:244-251.',
            'n' => 'Lactantes',
            'protocolo' => 'ABR por vía ósea en distintas edades.',
            'enlace' => 'https://doi.org/10.1097/00003446-198708000-00009',
            'nota' => 'El resumen (PMID 3653538) no lo dice; lo atribuye a este trabajo la revisión de Seo y cols. 2018 (A06, texto completo PMC5894486): "For infants, the wave V latencies evoked by BC clicks are shorter than those of AC clicks". El texto completo de Yang no se leyó.',
            'usa' => ['Vía ósea del lactante: más rápida que la aérea (cráneo sin suturar, oído medio con mesénquima).'],
        ],
        'A06' => [
            'cita' => 'Seo YJ et al. Update on bone-conduction auditory brainstem responses: a review. J Audiol Otol. 2018;22(2):53-58. PMID 29471611.',
            'n' => 'Revisión',
            'protocolo' => 'ABR por vía ósea en lactantes, niños y adultos.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/29471611/',
            'usa' => ['Vía ósea: las ondas I y III rara vez se identifican; en la app salen más chicas y más anchas que por vía aérea.'],
        ],
        'A07' => [
            'cita' => 'Stuart A, Yang EY, Stenstrom R, Reindorp AG. Auditory brainstem response thresholds to air and bone conducted clicks in neonates and adults. Am J Otol. 1993;14(2):176-182. PMID 8503493.',
            'n' => '20 neonatos de término y 20 adultos jóvenes normoyentes',
            'protocolo' => 'Umbral del ABR con click por vía aérea y ósea.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/8503493/',
            'usa' => [
                'Umbral óseo contra aéreo según la edad: adultos 3,75 dB nHL por aire y 18,75 por hueso (la vía ósea lee ~15 dB más alto); neonatos 3,75 y 1,25 (casi igual) (generador de perfil).',
            ],
        ],
    ];

    /** Tamizaje neonatal (NewbornScreening). Aportadas por el docente. */
    public const TAMIZAJE = [
        'N01' => [
            'cita' => 'Seehiranwong W, Saengrat P. Timing of newborn hearing screening effects on passing rates. Am J Perinatol. 2025. PMID 40759178.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/40759178/',
            'usa' => ['Tasas de pase de TEOAE y AABR por franja horaria.'],
        ],
        'N02' => [
            'cita' => 'Cheepcharoenrat C, Rerkasem A. Timing effect on TEOAE referral rates within and after 48 hours of birth. Int Arch Otorhinolaryngol. 2025. PMID 40735129.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/40735129/',
            'usa' => ['Tasas de "refiere" de TEOAE antes y después de las 48 horas.'],
        ],
        'N03' => [
            'cita' => 'OAE in universal hearing screening: which day after birth should we examine the newborns? PMID 14564092.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/14564092/',
            'usa' => ['Tasas de pase de TEOAE por día de vida.'],
        ],
        'N04' => [
            'cita' => 'Akinpelu OV et al. OAE in newborn hearing screening: systematic review of protocols. Int J Pediatr Otorhinolaryngol. 2014. PMID 24613088.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/24613088/',
            'usa' => ['Tasas de pase de TEOAE y momento del tamizaje.'],
        ],
        'N05' => [
            'cita' => 'Stewart DL et al. Universal newborn hearing screening with AABR: multisite investigation. J Perinatol. 2000. PMID 11190693.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/11190693/',
            'usa' => ['Tasas de pase del AABR.'],
        ],
        'N06' => [
            'cita' => 'Doyle KJ et al. Newborn hearing screening by OAE and AABR. Int J Pediatr Otorhinolaryngol. 1997;41(2):111-119.',
            'enlace' => 'Sin enlace',
            'usa' => ['Brecha entre TEOAE y AABR en las primeras horas.'],
        ],
        'N07' => [
            'cita' => 'Van Dyk M, Swanepoel DW, Hall JW 3rd. Outcomes with OAE and AABR in the first 48 h. Int J Pediatr Otorhinolaryngol. 2015. PMID 25921078.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/25921078/',
            'usa' => ['TEOAE refiere en más de la mitad de los sanos a pocas horas; el AABR pasa en ~85%.'],
        ],
        'N08' => [
            'cita' => 'Newborn hearing screening: early ear examination improves the pass rate. PMCID PMC10645159.',
            'enlace' => 'https://pmc.ncbi.nlm.nih.gov/articles/PMC10645159/',
            'usa' => ['Causa del "refiere" temprano: vérnix y líquido en el conducto, transitorio.'],
        ],
        'N09' => [
            'cita' => 'Lupoli et al. y Xiao et al., citados en Seehiranwong y Saengrat 2025 (N01).',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/40759178/',
            'usa' => ['Tasas de pase por franja horaria (series secundarias).'],
        ],
        'N10' => [
            'cita' => 'Nebraska DHHS, EHDI. Newborn Hearing Screening Protocol (basado en JCIH 2019).',
            'enlace' => 'Sin enlace',
            'usa' => ['Protocolo: tamizar lo más tarde posible antes del alta; "refiere" temprano = rescreening.'],
        ],
        'N11' => [
            'cita' => 'Joint Committee on Infant Hearing. Year 2019 Position Statement: Principles and Guidelines for Early Hearing Detection and Intervention Programs. J Early Hear Detect Interv. 2019;4(2):1-44.',
            'enlace' => 'https://doi.org/10.15142/fptk-b748',
            'usa' => [
                'Indicadores de riesgo del paciente neonato: peso < 1500 g, UCIN > 5 días, hiperbilirrubinemia con exanguinotransfusión, ototóxicos, infecciones congénitas.',
                'Peso y semanas mueven el tamizaje; las infecciones congénitas NO (son hipoacusia real, a veces tardía).',
                'Ficha PDF: línea "Indicadores de riesgo (JCIH 2019)".',
            ],
        ],
    ];

    /**
     * Acumetría: Rinne y Weber. Las cuatro se leyeron (la BSA completa, las
     * otras por su resumen en Europe PMC) el 2026-10-09.
     */
    public const ACUMETRIA = [
        'BSA2022RW' => [
            'cita' => 'British Society of Audiology (2022). Recommended Procedure: Rinne and Weber Tuning Fork Tests (OD104-51 v2). Turton L, Batty S.',
            'enlace' => 'https://www.thebsa.org.uk/wp-content/uploads/2023/10/OD104-51-BSA-Recommended-Procedure-Rinne-Weber-Tuning-Fork-Tests-February-2022.pdf',
            'protocolo' => 'Diapasón de 512 Hz; primero el Weber y después el Rinne, empezando por el oído al que lateralizó el Weber.',
            'usa' => [
                'Weber (§4.1.3): central con audición simétrica; al oído MEJOR en una sensorioneural asimétrica; al oído PEOR en una conductiva asimétrica, y al de mayor gap si la conductiva es de los dos lados. Es la regla del Weber automático.',
                'Weber: discrimina unos 5 dB de diferencia de vía ósea entre oídos (citando a Thiagarajan y Arjunan 2012).',
                'Rinne (§4.2.3): positivo = normal o sensorioneural; negativo = componente conductivo significativo. Distingue un gap de 17,5 a 30 dB (citando a Jacob 1993 y Burkey 1998); con menos de 17,5 dB tiene uso limitado.',
                'Falso negativo del Rinne: con una sensorioneural severa del lado examinado, la vía ósea cruza el cráneo y la oye la mejor cóclea. Se reconoce porque el Weber contradice (va al otro oído). Es la regla del falso negativo automático.',
                'Apéndice A: tabla de resultados Weber + Rinne y su interpretación (ver "Resultados esperados" arriba).',
            ],
        ],
        'KELLY2018' => [
            'cita' => 'Kelly EA, Li B, Adams ME. Diagnostic accuracy of tuning fork tests for hearing loss: a systematic review. Otolaryngol Head Neck Surg. 2018;159(2):220-230. doi:10.1177/0194599818770405. PMID 29661046.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/29661046/',
            'n' => '17 estudios, 3158 participantes (adultos y niños)',
            'usa' => [
                'El Rinne pasa de normal a anormal entre 13 y 40 dB de conductiva, según el estudio.',
                'El Weber pasa de normal a anormal entre 2,5 y 4 dB de asimetría.',
                'Rinne con 512 Hz: sensibilidad 16-87%, especificidad 55-100% para detectar conductiva (con 256 Hz, 43-91% y 50-100%).',
            ],
        ],
        'UNGAR2021' => [
            'cita' => 'Ungar OJ, Wengier A, Cavel O, Abergel A, Safadi A, Warshavsky A, et al. Does sinusitis affect lateralization of a tuning fork Weber test? Otol Neurotol. 2021;42:792-798. doi:10.1097/MAO.0000000000003086.',
            'enlace' => 'https://doi.org/10.1097/MAO.0000000000003086',
            'usa' => ['El Weber lateraliza normalmente hacia el oído con hipoacusia conductiva y se aleja del oído con hipoacusia sensorioneural.'],
        ],
        'STANK1979' => [
            'cita' => 'Stankiewicz JA, Mowry HJ. Clinical accuracy of tuning fork tests. Laryngoscope. 1979;89(12):1956-1963. doi:10.1288/00005537-197912000-00009.',
            'enlace' => 'https://doi.org/10.1288/00005537-197912000-00009',
            'protocolo' => 'Rinne, Weber y Bing con 256, 512 y 1024 Hz, contrastados con otoscopia, audiometría e impedanciometría.',
            'usa' => ['Para su teoría: los diapasones no predicen el tipo de hipoacusia con la frecuencia que sugiere la literatura. La app los da siempre "de libro".'],
        ],
    ];

    /**
     * Qué dice la literatura de cada umbral calibrable de la acumetría
     * (CaseBuilder::ACUMETRIA_UMBRALES). Lo muestra el editor de Normativas
     * junto a cada campo, para calibrar con la fuente a la vista.
     */
    public const ACUMETRIA_LITERATURA = [
        'rinne_gap' => [
            'texto' => 'El Rinne de 512 Hz distingue una conductiva con gap de 17,5 a 30 dB; bajo 17,5 dB tiene uso limitado (BSA 2022). Entre estudios, la transición va de 13 a 40 dB (Kelly 2018).',
            'fuentes' => ['BSA2022RW', 'KELLY2018'],
        ],
        'rinne_falso_negativo_aerea' => [
            'texto' => 'El falso negativo aparece con una pérdida sensorioneural severa del lado examinado: la vía ósea la oye la otra cóclea (BSA 2022). El valor de fábrica, 70 dB, es el piso de "severa" del BIAP en el escalón del audiómetro.',
            'fuentes' => ['BSA2022RW'],
        ],
        'weber_asimetria' => [
            'texto' => 'El Weber discrimina unos 5 dB de diferencia entre oídos (BSA 2022); la transición va de 2,5 a 4 dB de asimetría (Kelly 2018). El valor de fábrica es 10: con escalones de 5 dB, un umbral de 5 haría lateralizar cualquier diferencia de un escalón.',
            'fuentes' => ['BSA2022RW', 'KELLY2018'],
        ],
    ];

    /**
     * Resultados esperados de la acumetría según el tipo de pérdida, que es
     * lo que calcula el automático del caso. Sale del apéndice A de la BSA
     * 2022 y de su §4.1.3/§4.2.3. 'ejemplos' son claves de
     * CaseProfile::SCENARIOS (el test verifica que existan).
     */
    public const ACUMETRIA_PATRONES = [
        [
            'patron' => 'Audición normal o pérdida sensorioneural simétrica',
            'ejemplos' => ['normal', 'presbiacusia', 'nihl_cronica'],
            'weber' => 'Centrado',
            'rinne' => 'Positivo en los dos oídos',
            'fuentes' => ['BSA2022RW'],
        ],
        [
            'patron' => 'Conductiva de un oído',
            'ejemplos' => ['otoesclerosis', 'otitis_media', 'colesteatoma', 'tapon_cerumen'],
            'weber' => 'Al oído enfermo',
            'rinne' => 'Negativo en el oído enfermo si el gap alcanza el umbral; positivo en el sano',
            'fuentes' => ['BSA2022RW', 'UNGAR2021'],
        ],
        [
            'patron' => 'Conductiva de los dos oídos',
            'ejemplos' => ['otitis_media'],
            'weber' => 'Al oído con más gap; centrado si los gaps son parejos',
            'rinne' => 'Negativo en los dos (donde el gap alcance el umbral)',
            'fuentes' => ['BSA2022RW'],
        ],
        [
            'patron' => 'Sensorioneural asimétrica (no severa)',
            'ejemplos' => ['meniere', 'schwannoma', 'subita'],
            'weber' => 'Al oído sano',
            'rinne' => 'Positivo en los dos oídos',
            'fuentes' => ['BSA2022RW', 'UNGAR2021'],
            'nota' => 'La BSA advierte que con una sensorioneural de larga data en un oído el Weber puede salir central; la app lo da lateralizado.',
        ],
        [
            'patron' => 'Sensorioneural severa o profunda de un oído (cófosis)',
            'ejemplos' => ['parotiditis', 'subita'],
            'weber' => 'Al oído sano',
            'rinne' => 'FALSO negativo en el oído enfermo (lo oye la otra cóclea); positivo en el sano',
            'fuentes' => ['BSA2022RW'],
            'nota' => 'Weber y Rinne se contradicen: el Weber va al sano y el Rinne "conductivo" está en el enfermo. Esa contradicción es la que delata el falso negativo.',
        ],
        [
            'patron' => 'Mixta de un oído',
            'ejemplos' => ['mixta_otitis_cronica'],
            'weber' => 'Variable: el gap lo lleva al oído enfermo y la pérdida coclear al sano; si se compensan, centrado',
            'rinne' => 'Negativo en el oído enfermo si el gap alcanza el umbral',
            'fuentes' => ['BSA2022RW'],
            'nota' => 'La app suma los dos efectos (diferencia de gap más diferencia de vía ósea) y lateraliza hacia donde pesa más.',
        ],
    ];

    /**
     * Impedanciometría. Leídas por su resumen en Europe PMC (y la guía de GSI
     * en su sitio) el 2026-10-09.
     */
    public const IMPEDANCIOMETRIA = [
        'GSI-AR' => [
            'cita' => 'Grason-Stadler (GSI). Acoustic Reflex Testing (guía de pruebas). Consultada 2026-10-09.',
            'enlace' => 'https://grason-stadler.com/education/guides/acoustic-reflexes',
            'nota' => 'Guía de un fabricante, sin autor ni fecha.',
            'usa' => [
                'Tone Decay: tono de 500 o 1000 Hz, 10 dB sobre el umbral del reflejo, contralateral; decae si la amplitud cae al 50% del pico, típicamente dentro de los 10 s.',
                'El decay apoya la sospecha de patología retrococlear.',
            ],
        ],
        'COOK1999' => [
            'cita' => 'Cook RD, Ferguson MO, Hall JW 3rd, Grose JH, Pillsbury HC. The effects of amplitude modulation on acoustic reflex decay. Audiol Neurootol. 1999;4(2):104-113. doi:10.1159/000013827.',
            'enlace' => 'https://doi.org/10.1159/000013827',
            'usa' => ['El decay rápido con tono puro de 1000 Hz o menos es el signo clásico de lesión neural; en frecuencias más altas también decaen los oídos normales. Por eso la pantalla Tone Decay solo ofrece 500 y 1000 Hz.'],
        ],
        'ROSENHALL1979' => [
            'cita' => 'Rosenhall U, Lidén G, Nilsson E. Stapedius reflex decay in normal hearing subjects. J Am Audiol Soc. 1979;4(4):157-162.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/422428/',
            'n' => '100 oídos normales',
            'usa' => ['En la mayoría de los oídos sanos el reflejo pierde menos del 10% a los 10 s con un tono 10 dB sobre el umbral: en la app el oído sin decay pierde 6%.'],
        ],
        'HIRSCH1983' => [
            'cita' => 'Hirsch A. The stapedius reflex tests in retrocochlear hearing disorders. Audiology. 1983;22(5):463-470. doi:10.3109/00206098309072807.',
            'enlace' => 'https://doi.org/10.3109/00206098309072807',
            'n' => '97 tumores del VIII par',
            'usa' => ['95 de 97 oídos con tumor del VIII par tenían el umbral del reflejo elevado o decay patológico: el decay del reflejo sale del componente retrococlear del perfil (CaseProfile::reflexDecay).'],
        ],
        'DEBRUYNE1992' => [
            'cita' => 'Debruyne F. Clinical observations on the on-off effect of the acoustic stapedius reflex. Clin Otolaryngol Allied Sci. 1992;17(1):10-12. doi:10.1111/j.1365-2273.1992.tb00979.x.',
            'enlace' => 'https://doi.org/10.1111/j.1365-2273.1992.tb00979.x',
            'usa' => ['El efecto ON-OFF aparece en la otosclerosis, la disyunción de cadena y algunas sensorioneurales (un quinto con Ménière): es una forma de la curva, no el decay retrococlear. Por eso la forma no se deriva del perfil y la elige el docente.'],
        ],
        'CAMICAS1992' => [
            'cita' => 'Camicas M. Interprétation acoustique et mécanique de l\'effet «on-off». Rev Laryngol Otol Rhinol (Bord). 1992;113(4):355-358.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/1344554/',
            'usa' => ['ON-OFF: doble deflexión al comenzar y al terminar el estímulo, muy frecuente en la otoespongiosis incipiente (pantalla Reflejos, curva ON-OFF).'],
        ],
        'COLLETTI1987' => [
            'cita' => 'Colletti V, Fiorino FG. Stapedius reflex in the monitoring of NaF treatment of subclinical otosclerosis. Acta Otolaryngol. 1987;104(5-6):447-453.',
            'enlace' => 'https://pubmed.ncbi.nlm.nih.gov/3434266/',
            'usa' => ['El ON-OFF puede ser parcial o completo y, al avanzar la otosclerosis, el reflejo termina ausente.'],
        ],
        'WILLIAMS1975' => [
            'cita' => 'Williams PS. A tympanometric pressure swallow test for assessment of eustachian tube function. Ann Otol Rhinol Laryngol. 1975;84(3 Pt 1):339-343. doi:10.1177/000348947508400309.',
            'enlace' => 'https://doi.org/10.1177/000348947508400309',
            'usa' => ['ETF con membrana íntegra: timpanograma de base, conducto presurizado y deglución. Tras la presión positiva el pico se corre a negativo y tras la negativa a positivo si la trompa abre.'],
        ],
        'LU2026' => [
            'cita' => 'Lu CY, Wang JJ. Functional assessment beyond type A tympanograms: pressure-swallow testing for chronic Eustachian tube dysfunction in a Taiwanese cohort. Diagnostics (Basel). 2026;16(17):2738. doi:10.3390/diagnostics16172738.',
            'enlace' => 'https://doi.org/10.3390/diagnostics16172738',
            'n' => '100 controles y 52 con disfunción tubaria obstructiva',
            'usa' => ['Magnitudes de la prueba de membrana íntegra: diferencia máxima entre picos de 11 daPa (RIC 6-17) en sanos y 0 daPa (RIC 0-2) con disfunción; corte exploratorio de 4 daPa o menos. En la app: 8-18 daPa con trompa normal, 0-2 con disfunción.'],
        ],
        'LEE2026' => [
            'cita' => 'Lee DH, Heo Y, Na HS, Lee S, Oh SJ, Choi SW. Clinical utility of modified inflation-deflation test in Eustachian tube function testing. Diagnostics (Basel). 2026;16(16):2534. doi:10.3390/diagnostics16162534.',
            'enlace' => 'https://doi.org/10.3390/diagnostics16162534',
            'n' => '192 oídos con membrana perforada',
            'usa' => ['ETF con membrana perforada: presión en el conducto y tres aperturas de la trompa; con disfunción queda más presión residual tras las tres. En la app, con trompa permeable cada deglución deja el 35% de la presión.'],
        ],
        'SMITH2015' => [
            'cita' => 'Smith ME, Tysome JR. Tests of Eustachian tube function: a review. Clin Otolaryngol. 2015;40(4):300-311. doi:10.1111/coa.12428.',
            'enlace' => 'https://doi.org/10.1111/coa.12428',
            'usa' => ['Para su teoría: ninguna prueba de función tubaria es estándar de oro; se interpretan junto con la clínica. La app las da siempre "de libro".'],
        ],
        'BSA2024' => [
            'cita' => 'British Society of Audiology. Recommended Procedure: Tympanometry and Acoustic Reflex Thresholds. BSA; 2024 (enmiendas menores 2025 y marzo 2026).',
            'enlace' => 'https://www.thebsa.org.uk/wp-content/uploads/2026/03/BSA-Recommended-Procedure-Tympanometry-Acoustic-Reflex-Thresholds-March-2026-minor-revision.pdf',
            'usa' => [
                'Volumen del conducto (§11.1.4): la sonda ocluida da un volumen chico y la perforación abierta suma el oído medio y da uno anormalmente grande; las dos con curva plana. 90% normal del adulto 0,6-2,2 cm3; 3,6 cm3 o más, distinto del otro oído, sugiere perforación. En la app: tapón = B con volumen bajo, perforación = B con volumen alto (CaseBuilder::earVolume).',
                'Reflejos (§10.3): el nivel del estímulo se expresa preferentemente en dB HL y puede expresarse en dB SPL aplicando correcciones para compararlo con las normas; no se recomienda presentar sobre 105 dB HL. LabSim los informa en dB SPL (decisión docente del 2026-09-14) y hace la corrección con el RETSPL de cada transductor (AT235).',
            ],
        ],
        'SHANKS1992' => [
            'cita' => 'Shanks JE, Stelmachowicz PG, Beauchaine KL, Schulte L. Equivalent ear canal volumes in children pre- and post-tympanostomy tube insertion. J Speech Hear Res. 1992;35(4):936-941. doi:10.1044/jshr.3504.936.',
            'enlace' => 'https://doi.org/10.1044/jshr.3504.936',
            'n' => '334 niños de 6 semanas a 6,7 años',
            'usa' => ['Un volumen de 1,0 cm3 o más indica membrana perforada (o tubo permeable) con el menor error. En la app la perforación de un niño queda siempre en 1,0 cm3 o más.'],
        ],
        'AT235' => [
            'cita' => 'Interacoustics A/S. AT235 / AT235h Impedance Audiometer: Technical Specifications (tabla 2, valores de referencia del estímulo). Consultada 2026-10-15.',
            'enlace' => 'https://doc.es.aau.dk/fileadmin/doc/labs_facillities/acoustics/man/AT235/Spec_AT235.pdf',
            'nota' => 'Hoja técnica de un fabricante. Los valores de los tonos son los de ISO 389-1 (TDH39) e ISO 389-2 (EAR-3A en acoplador de 2 cc) que la misma hoja cita.',
            'usa' => [
                'RETSPL del reflejo (CaseProfile::REFLEX_RETSPL_DB): ipsi por la sonda 5,5 / 0 / 3,0 / 5,5 dB SPL y contra por el TDH39 11,5 / 7 / 9 / 9,5 dB SPL en 500 / 1000 / 2000 / 4000 Hz. Con eso el umbral del modelo (dB HL) se informa en dB SPL.',
                'Rango de medida 0,1-6,0 ml: tope del volumen alto de la perforación.',
            ],
        ],
        'BROOKS1968' => [
            'cita' => 'Brooks DN. An objective method of detecting fluid in the middle ear. Int Audiol. 1968;7(3):280-286. doi:10.3109/05384916809074333.',
            'enlace' => 'https://doi.org/10.3109/05384916809074333',
            'nota' => 'Datos bibliográficos verificados en Crossref; el texto completo no se leyó. La fórmula (altura del pico sobre la recta a ±50 daPa, dividida por la altura del pico) es la forma de cociente con que se enseña.',
            'usa' => ['Gradiente del timpanograma en el sentido clásico (1 en punta, 0 plana): Z.move y z_generator.gradiente_clasica en la app, CaseCharts::gradienteDe en la ficha. Hasta 2026-10-15 se informaba el complemento.'],
        ],
        'KOEBSELL1986' => [
            'cita' => 'Koebsell KA, Margolis RH. Tympanometric gradient measured from normal preschool children. Audiology. 1986;25(3):149-157. doi:10.3109/00206098609078381.',
            'enlace' => 'https://doi.org/10.3109/00206098609078381',
            'usa' => ['La gradiente es una medida de la forma del timpanograma cerca del pico; de las ocho variantes probadas, la preferida es el ancho a media altura (TW), que es el que fija ANCHOS_JERGER.'],
        ],
    ];

    /** Normas y clasificaciones. */
    public const NORMAS = [
        'S01' => [
            'cita' => 'ISO 7029:2017. Acoustics -- Statistical distribution of hearing thresholds related to age and gender.',
            'enlace' => 'https://www.iso.org/standard/42916.html',
            'usa' => [
                'Generador de casos: umbral mediano esperable por edad y sexo, que se suma al cuadro (pestaña Armado).',
                'Edad desde la que se aplica la desviación por edad (18 años).',
            ],
        ],
        'S02' => [
            'cita' => 'BIAP. Recomendación 02/1: Clasificación audiométrica de las deficiencias auditivas.',
            'enlace' => 'https://www.biap.org',
            'usa' => [
                'Grado de hipoacusia por promedio de 500, 1000, 2000 y 4000 Hz en vía aérea (normal hasta 20 dB HL).',
                'Generador: escala el cuadro para que el promedio caiga en el grado pedido.',
                'Ficha PDF: promedios BIAP aéreo y óseo.',
            ],
        ],
        'S03' => [
            'cita' => 'American Speech-Language-Hearing Association. Guidelines for audiometric symbols. ASHA. 1990;32(Suppl 2):25-30.',
            'enlace' => 'Sin enlace',
            'usa' => ['Símbolos del audiograma en el editor del caso y en el PDF.'],
        ],
    ];

    /**
     * Técnicas de examen tal como las enseña el docente, paso a paso. Son
     * la referencia contra la que se evalúa lo que hace el alumno (ver
     * 'usa'), así que se escriben como reglas que se puedan medir en el
     * registro de acciones.
     *
     * 'fuentes' dice qué pasos respalda cada fuente (la ficha de la cita está
     * en FUENTES_TECNICAS, ver fuentesTecnica()). Solo entra lo que la fuente
     * respalda y se leyó; lo que difiere o no se pudo verificar va a
     * docs/observaciones_tecnicas.md, para investigarlo.
     */
    public const TECNICAS = [
        'T00' => [
            'titulo' => 'Orden de la audiometría',
            'resumen' => 'Las pruebas se hacen siempre en el mismo orden.',
            'pasos' => [
                'Umbrales aéreos (T01).',
                'Logoaudiometría.',
                'Tinnitumetría.',
                'Pruebas supraliminares.',
                'Umbrales óseos (T02).',
            ],
            'usa' => [
                'Indicador "Orden de las pruebas" de la atención (AudiometriaTecnica), que ven el docente y el alumno.',
            ],
            'fuentes' => [
                'ISO2010' => ['usa' => ['La vía aérea antes que la ósea (4.1).']],
                'ISP2012' => ['usa' => ['En la evaluación médico-legal (§2), logoaudiometría, tinnitumetría y supraliminares van en ese orden, después de los umbrales. El documento lo da como orden de secciones, no de aplicación.']],
            ],
            'nota' => 'Decisión docente: la vía ósea va al final para hacer primero todo lo que va con fonos y cambiar el transductor una sola vez. Las fuentes que ordenan la batería la ponen justo después de la aérea (docs/observaciones_tecnicas.md). La tinnitumetría (T03) se reconoce por sus instrucciones del talkback.',
        ],
        'T01' => [
            'titulo' => 'Umbrales tonales por vía aérea',
            'resumen' => 'Técnica determinista y ordenada: siempre los mismos pasos, en el mismo orden.',
            'pasos' => [
                'Se parte por el oído mejor según los umbrales del caso. Partir por el otro oído ya es un error de técnica.',
                'Cada estímulo dura entre 1 y 2 segundos.',
                'Familiarización en 1 kHz: se parte en 40 dB HL. Si no responde, se sube de 10 en 10 dB hasta la primera respuesta.',
                'Desde la primera respuesta comienza la técnica: se baja de 10 en 10 dB mientras responda.',
                'Cuando no responde, se sube de 5 en 5 dB para precisar el umbral: el umbral es el nivel que responde a 2 de 3 o 3 de 5 estímulos en ascenso.',
                'Orden de frecuencias: 1, 2, 3, 4, 6 y 8 kHz; luego 500, 250 y 125 Hz.',
                'Cada frecuencia nueva parte 10 dB sobre el umbral de la frecuencia anterior. Si no responde, se sube de 10 en 10 dB hasta la primera respuesta (familiarización) y luego sigue la técnica.',
                'Al terminar se repite 1 kHz para confirmar. Si da una diferencia mayor a 10 dB respecto de la primera vez, se repite todo el umbral.',
                'Luego el otro oído, con la misma técnica: familiarización en 1 kHz desde 40 dB HL, el mismo orden de frecuencias y la repetición de 1 kHz.',
            ],
            'usa' => [
                'Indicador "Umbrales aéreos" de la atención (AudiometriaTecnica), que ven el docente y el alumno. Los números se ajustan por curso.',
            ],
            'fuentes' => [
                'ISP2018' => ['usa' => [
                    'Se parte por el oído que impresiona con mejor audición.',
                    'Estímulos de 1 a 2 segundos.',
                    'Familiarización en 1 kHz a 40 dB HL.',
                    'Subir de 5 en 5 dB; umbral con 3 de 5.',
                    'Orden 1000, 2000, 3000, 4000, 6000, 8000, 500 y 250 Hz.',
                ]],
                'ISP2012' => ['usa' => [
                    'Se parte por el oído mejor y luego se evalúa el otro (§2.2.2.1).',
                    'Estímulos de 1 a 2 segundos (§1.2.1).',
                ]],
                'ASHA2005' => ['usa' => [
                    'Se parte por el oído mejor cuando se lo puede identificar.',
                    'Estímulos de 1 a 2 segundos.',
                    'Subir de 5 en 5 dB; umbral con al menos 2 de 3 respuestas en ascenso.',
                    'Orden 1, 2, 3, 4, 6 y 8 kHz; luego 500, 250 y 125 Hz.',
                    'Se repite 1 kHz.',
                    'El otro oído con el mismo procedimiento.',
                ]],
                'BSA2018' => ['usa' => [
                    'Familiarización en 1 kHz a 40 dB HL, subiendo de 10 en 10 dB hasta la respuesta (§6.6).',
                    'Tras responder, bajar de 10 en 10 dB hasta que no responda; subir de 5 en 5 dB (§6.7).',
                    'Repetir 1 kHz al final del primer oído y, si difiere, repetir el oído completo (§6.4).',
                ]],
                'ISO1989' => ['usa' => [
                    'Estímulos de 1 a 2 segundos (6.2.1).',
                    'Bajar de 10 en 10 dB hasta que no responda y subir de 5 en 5 dB (6.2.3.1).',
                    'Umbral con 3 de 5 (método completo) o 2 de 3 (abreviado) en ascenso.',
                    'Orden desde 1 kHz hacia los agudos y luego los graves; al final se repite 1 kHz (6.1).',
                ]],
                'ISO2010' => ['usa' => ['Se parte por el oído que se considera más sensible (4.4).']],
            ],
            'nota' => 'Técnica tal como la enseña el docente, contrastada con la literatura y la normativa el 2026-10-08. Lo que difiere o no se pudo verificar está en docs/observaciones_tecnicas.md.',
        ],
        'T02' => [
            'titulo' => 'Umbrales tonales por vía ósea',
            'resumen' => 'La misma técnica de la vía aérea (T01), con otro rango de frecuencias y partiendo por el otro oído.',
            'pasos' => [
                'Se toman al final, después de las pruebas supraliminares (T00): todo lo que va con fonos se hace primero y el transductor se cambia una sola vez.',
                'Frecuencias de 250 Hz a 4 kHz.',
                'Se parte por el oído peor según los umbrales del caso.',
                'Misma técnica que la vía aérea: familiarización en 1 kHz desde 40 dB HL, bajar de 10 en 10 dB, subir de 5 en 5 dB, umbral con 2 de 3 o 3 de 5, y cada frecuencia nueva parte 10 dB sobre el umbral de la anterior.',
                'Orden de frecuencias: 1, 2, 3 y 4 kHz; luego 500 y 250 Hz.',
                'Al terminar se repite 1 kHz para confirmar. Si da una diferencia mayor a 10 dB respecto de la primera vez, se repite todo el umbral.',
                'Luego el otro oído, con la misma técnica.',
                'No siempre se toman: en un oído sano no hacen falta.',
            ],
            'usa' => [
                'Indicador "Umbrales óseos" de la atención (AudiometriaTecnica), que ven el docente y el alumno. Los números se ajustan por curso.',
            ],
            'fuentes' => [
                'ISP2012' => ['usa' => [
                    'Frecuencias de 250 a 4000 Hz.',
                    'Se parte por el oído con peor vía aérea.',
                ]],
                'PREXOR' => ['usa' => ['Vía ósea de 250 a 4000 Hz (ficha del Anexo 12.3).']],
                'ASHA2005' => ['usa' => [
                    'El procedimiento es el mismo sea cual sea el transductor.',
                    'Octavas de 250 a 4000 Hz, más 3000 Hz.',
                    'Orden 1, 2, 3 y 4 kHz; luego 500 y 250 Hz.',
                ]],
                'BSA2018' => ['usa' => [
                    'Se parte por el oído peor (§7.1).',
                    'La misma búsqueda de umbral que la vía aérea (§7.5, remite a §6.7).',
                ]],
                'NTP285' => ['usa' => ['La vía ósea interesa cuando la vía aérea está alterada (sobre 25 dB).']],
            ],
            'nota' => 'Técnica tal como la enseña el docente, contrastada con la literatura y la normativa el 2026-10-08. Lo que difiere o no se pudo verificar está en docs/observaciones_tecnicas.md. Falta agregar el enmascaramiento.',
        ],
        'T03' => [
            'titulo' => 'Tinnitumetría (acufenometría)',
            'resumen' => 'Describe el acúfeno comparándolo con los sonidos del audiómetro: tono, intensidad, nivel mínimo de enmascaramiento e inhibición residual.',
            'pasos' => [
                'Se hace cuando el paciente tiene acúfeno el día del examen. Un acúfeno pulsátil no se iguala: se deriva para buscar su causa.',
                'Va después de la logoaudiometría y antes de las supraliminares (T00).',
                'Los sonidos de comparación van al oído contrario si el acúfeno es de un lado, y al oído donde suena más débil si es de los dos lados y asimétrico. El enmascaramiento y la inhibición residual van al oído del acúfeno.',
                'Tipo de sonido: tono puro para un pito o silbido; ruido (banda estrecha o blanco) para un siseo.',
                'Tono: se presentan tres estímulos de distinta frecuencia, a un nivel que oiga cómodo, y se pregunta cuál se parece más a su ruido. Se afina con las frecuencias vecinas de la elegida, comparando de a dos.',
                'Control de octava: al final se presenta la frecuencia una octava arriba y una abajo de la elegida.',
                'Intensidad: con la frecuencia elegida, se parte bajo el umbral y se sube de 1 en 1 dB hasta que el sonido y el acúfeno suenen igual de fuertes. Se anota en dB HL y en dB SL (menos el umbral del mismo estímulo en el mismo oído).',
                'Nivel mínimo de enmascaramiento (NME): en el oído del acúfeno, ruido de banda estrecha centrado en su frecuencia o ruido blanco, subiendo hasta que el paciente deja de oír su acúfeno.',
                'Inhibición residual: en el oído del acúfeno, un tono o ruido una octava abajo de su frecuencia. Se le dice "Escuche mi pitido; avíseme cuando solo escuche el mío y no el suyo" y se sube hasta que el paciente dice que ya solo escucha el del audiómetro. Desde ese nivel se suben 15 dB y se deja sonar un minuto. Al apagarlo se pregunta cómo está el acúfeno (negativa, parcial o total) y se vuelve a preguntar un minuto después.',
                'El estímulo de la inhibición residual (ese nivel + 15 dB) no puede pasar el LDL: si no cabe, no se hace y se anota por qué.',
            ],
            'usa' => [
                'Indicador "Tinnitumetría" de la atención (AudiometriaTecnica), que ven el docente y el alumno.',
                'Respuestas del paciente en el audiómetro (src/audiometria/acufeno.py), con las instrucciones del talkback de la prueba.',
            ],
            'fuentes' => [
                'ISP2012' => ['usa' => ['La tinnitumetría es parte de la evaluación audiológica médico-legal, después de la logoaudiometría y antes de las supraliminares (§2).']],
            ],
            'nota' => 'Técnica tal como la enseña el docente (libro, H06). No hay norma ISO para la acufenometría. La literatura mide la inhibición residual con el mismo ruido del NME, centrado en el acúfeno, a NME + 10 dB; aquí va una octava abajo, 15 dB sobre el nivel en que ese mismo estímulo tapa el acúfeno (docs/observaciones_tecnicas.md).',
        ],
        'T04' => [
            'titulo' => 'Enmascaramiento tonal: cuándo y con cuánto',
            'resumen' => 'Se enmascara donde el tono cruza al otro oído, con el ruido entre el mínimo y el máximo.',
            'pasos' => [
                'Vía aérea: se enmascara cuando el estímulo menos la atenuación interaural llega a la vía ósea del otro oído.',
                'Vía ósea: se enmascara cuando la vía ósea del otro oído es mejor (la atenuación interaural ósea es 0).',
                'El ruido va al oído que no se estudia.',
                'El ruido queda entre el mínimo (bajo él, el tono sigue cruzando) y el máximo (sobre él, el ruido tapa también el oído estudiado).',
                'Enmascarar donde el tono no cruza no es un error, pero no hacía falta.',
            ],
            'usa' => [
                'Indicador "Enmascaramiento" de la atención (AudiometriaTecnica), que ven el docente y el alumno: el mínimo y el máximo son los mismos del motor (CaseMasking).',
            ],
            'fuentes' => [],
            'nota' => 'Solo cuándo enmascarar y si el ruido quedó en la meseta. El nivel inicial del ruido y la búsqueda de la meseta paso a paso quedan pendientes.',
        ],
        'T06' => [
            'titulo' => 'Otoscopía',
            'resumen' => 'Libro, H1. Se evalúa solo si el alumno usó el otoscopio con el paciente.',
            'pasos' => [
                'Se le explica al paciente antes de examinar (con el botón del otoscopio o en la conversación).',
                'Se examinan los dos oídos, empezando por el que menos probablemente esté alterado (cuando la ficha deja saberlo).',
                'Se tracciona el pabellón hacia arriba y atrás (hacia abajo y atrás en el menor de 3 años) antes de mirar.',
                'Se usa el espéculo más grande que entra cómodo: el de adulto desde los 6 años.',
                'El informe dice lo que se ve (cuando la foto viene de la biblioteca de otoscopías y se sabe qué muestra).',
            ],
            'usa' => ['Sección "Otoscopía" de la técnica de la atención (OtoscopiaTecnica), que ven el docente y el alumno.'],
            'fuentes' => [],
            'nota' => 'Sin informe de otoscopía es advertencia: no todas las atenciones lo piden.',
        ],
        'T07' => [
            'titulo' => 'Acumetría con diapasones',
            'resumen' => 'Libro, H2. Se evalúa solo si el alumno apoyó el diapasón en el paciente.',
            'pasos' => [
                'La otoscopía va antes (si no se hizo en la atención, es advertencia).',
                'Se le explica al paciente antes de apoyar el diapasón (con el botón o en la conversación).',
                'Rinne y Weber con el diapasón de 512 Hz.',
                'Rinne en los dos oídos, frente al conducto y en la mastoides con el mismo golpe, preguntando dónde lo escucha más fuerte.',
                'Después el Weber, en la línea media, y se pregunta dónde lo escucha (con el diapasón puesto o recién retirado).',
                'Lo anotado en el informe corresponde a lo que contestó el paciente.',
            ],
            'usa' => ['Sección "Diapasones" de la técnica de la atención (AcumetriaTecnica), que ven el docente y el alumno.'],
            'fuentes' => [],
            'nota' => 'Rinne primero, como lo enseña la autora del capítulo y el protocolo del laboratorio. La BSA 2022 hace el Weber primero y parte el Rinne por el oído al que lateralizó; no se exige.',
        ],
        'T08' => [
            'titulo' => 'Impedanciometría',
            'resumen' => 'Libro, H7. Cada prueba se evalúa si el alumno la hizo en algún oído; entonces se pide completa en los oídos donde se puede medir.',
            'pasos' => [
                'Otoscopía antes de la sonda; explicar el examen y avisar los sonidos fuertes antes de los reflejos (con el botón o en la conversación).',
                'En el menor de 6 meses, sonda de 1000 Hz.',
                'Timpanograma en cada oído realizable, antes de sus reflejos.',
                'Reflejos ipsilaterales y contralaterales en 500, 1000, 2000 y 4000 Hz (los contralaterales solo si el otro oído también se puede medir).',
                'Mientras no hay reflejo se sube de 5 en 5 dB, hasta encontrar el umbral (o hasta 100 dB si no aparece).',
                'Deterioro del reflejo en 500 o 1000 Hz, donde hay reflejo, 10 dB sobre su umbral; sin sospecha retrococlear no hacía falta.',
                'Función tubaria: la prueba de membrana íntegra o la de perforada según la membrana; en la íntegra, timpanograma basal antes de las maniobras.',
            ],
            'usa' => ['Sección "Impedanciometría" de la técnica de la atención (ImpedanciometriaTecnica), que ven el docente y el alumno.'],
            'fuentes' => [],
            'nota' => 'Meter la sonda en un oído no realizable es falta grave (FaltasGraves) y no se cuenta de nuevo aquí. Las instrucciones se exigen desde el 31-10-2026 y la otoscopía previa desde el 06-11-2026, cuando llegaron a la app.',
        ],
        'T10' => [
            'titulo' => 'Potenciales evocados (PEATC, ECochG, corticales, P300, MMN, VEMP)',
            'resumen' => 'Las tablas del OSCE (OsceApp) sobre el informe que sube la app, un examen por informe. Se evalúa si el alumno subió el informe.',
            'pasos' => [
                'Cada curva con la configuración del examen que espera el OSCE (estímulo, polaridad, tasa, filtros, transductor, ventana; en el P300 y la MMN la tarea del paciente); la polaridad alternada admite rarefacción y condensación en par, mismo oído y nivel. Ganancia, rechazo de artefacto y oddball, una vez en el equipo.',
                'La estrategia del OSCE para ese examen, oído por oído en el orden de las curvas. PEATC: los dos oídos, partir en 80, bajar de 20 en 20 con respuesta, subir de 10 en 10 sin ella (a 90-100 si no hay respuesta al partir), replicar la máxima y el umbral. cVEMP: bajar de 10, subir de 5, replicar la máxima, los dos oídos. ECochG, corticales y oVEMP: los dos oídos y replicar la máxima.',
                'Impedancias en norma al registrar.',
                'Marcaje: las ondas del examen (PEATC I, III y V en la máxima y V en las demás; ECochG PS y PA; corticales P1, N1, P2; P300 N1, P2, P3; MMN; VEMP p13-n23 y n10-p16) con la tolerancia del OSCE, sin marca donde ese oído no responde. En los corticales, en el canal de lectura.',
                'Umbral (PEATC y cVEMP) a ±10 dB del real.',
            ],
            'usa' => ['Una sección por examen en la técnica de la atención (PotencialesTecnica), que ven el docente y el alumno.'],
            'fuentes' => [],
            'nota' => 'La verdad (latencias y umbral reales) la manda la app aparte del informe; en los informes de antes se recalculó con el generador y solo se usa en las curvas donde reproduce el trazo guardado. En los multicanal solo cuenta el canal de lectura: tres canales de una captura no son una réplica. Cada error cuenta una vez.',
        ],
        'T09' => [
            'titulo' => 'Anamnesis (entrevista con el paciente)',
            'resumen' => 'Libro, H1. Se lee del chat: qué temas cubrió el alumno, preguntando o porque el paciente lo contó.',
            'pasos' => [
                'Motivo de consulta, desde cuándo y cómo empezó, un oído o los dos.',
                'Síntomas: acúfeno (pesa el doble: decide la tinnitumetría), vértigo, dolor, secreción, plenitud.',
                'Antecedentes otológicos (otitis, perforaciones, cirugías, audífonos, exámenes anteriores), mórbidos, fármacos, ruido y familia.',
                'En el menor de 6 años: embarazo, parto y tamizaje; lenguaje y conducta auditiva; otitis; familia.',
            ],
            'usa' => ['Sección "Entrevista" de la técnica de la atención (EntrevistaTecnica), que ven el docente y el alumno. Por curso se puede dejar solo el acúfeno (parámetro "Entrevista con el paciente").'],
            'fuentes' => [],
            'nota' => 'Se reconoce por palabras en el chat, probadas contra 2.312 mensajes reales de ETMP176 y ETMP196; no cuenta la instrucción de un examen.',
        ],
        'T10' => [
            'titulo' => 'Deterioro tonal: Carhart, Rosemberg y STAT',
            'resumen' => 'Pruebas de adaptación: si el oído sostiene un tono continuo un minuto. Se lee del registro del audiómetro, corrida por corrida (oído y frecuencia).',
            'pasos' => [
                'Tono continuo por vía aérea, un oído a la vez.',
                'Carhart: instrucción "Mano levantada"; parte en el umbral del oído (hasta 5 dB sobre él). Si el paciente baja la mano antes del minuto, se sube 5 dB sin cortar el tono y el minuto empieza de nuevo. Termina cuando oye un minuto entero en un nivel, o en el techo (salida máxima o LDL).',
                'Rosemberg: la misma instrucción, desde 10 dB sobre el umbral. Cada vez que baja la mano se suben 5 dB sin cortar, pero el minuto es uno solo desde que se prende el tono.',
                'Carhart y Rosemberg: en dos frecuencias contiguas de cada oído, de 500 Hz a 4 kHz. Ruido en el otro oído donde el tono cruza (el nivel menos la atenuación interaural alcanza su vía ósea), entre el mínimo y el máximo, como en los umbrales (T04).',
                'STAT: antes, el LDL en esa frecuencia y oído; si llega al nivel de la prueba, el STAT no se hace ahí. Instrucción "Ruido blanco contralateral", ruido blanco a 90 dB en el otro oído y tono a 100 dB HL (105 en 1 kHz) en 500 Hz, 1 kHz y 2 kHz, sin subir ni bajar. Dura un minuto o hasta que el paciente baja la mano.',
                'Lo que se anota: en Carhart y Rosemberg, los dB que se subieron (0 a 5 normal, 10 a 25 coclear, 30 o más retrococlear); en el STAT, positivo si no sostuvo el minuto.',
            ],
            'usa' => [
                'Sección "Deterioro tonal" de la técnica de la audiometría (AudiometriaDeterioro), que ven el docente y el alumno.',
                'Qué prueba hizo el alumno lo deduce el motor del audiómetro por el nivel de partida (audio_deterioro_tonal).',
            ],
            'fuentes' => [],
            'nota' => 'Criterios del docente (2026-11-27): dos frecuencias contiguas, ruido solo donde el tono cruza, el cronómetro del equipo no se exige (se miden los tiempos) y el LDL antes del STAT. El minuto se acepta desde 55 s; el Rosemberg, hasta 75 s. Ver docs/decisiones.md, "Deterioro tonal".',
        ],
        'T11' => [
            'titulo' => 'LDL (umbral de molestia)',
            'resumen' => 'Libro, H05 §6. Hasta dónde se puede subir sin molestar y si el campo dinámico se estrecha. Va en toda audiometría y antes de las supraliminares.',
            'pasos' => [
                'Instrucción "Pitos fuertes": avisar apenas un tono moleste, sin esperar a no aguantarlo.',
                'Tonos cortos, de menos de 1 s, de 250 Hz a 4 kHz en los dos oídos.',
                'Partir en 80 dB HL y subir de 5 en 5 hasta que avise o hasta la salida máxima.',
                'Antes de anotar, confirmar que molesta ("¿Molesto o fuerte?"): a veces solo sonó fuerte.',
                'Campo dinámico = LDL − umbral.',
            ],
            'usa' => ['Sección "LDL" de la técnica de la audiometría (AudiometriaSupraliminar), que ven el docente y el alumno. Que se haga lo exige "Pruebas que correspondían" (T05).'],
            'fuentes' => [],
            'nota' => 'El paciente avisa con la mano; hasta el 2026-11-13, de palabra. El falso aviso (fuerte por molesto, 30 % de las veces) lo sortea la app y queda en el registro.',
        ],
        'T12' => [
            'titulo' => 'Reclutamiento: SISI, Fowler, Reger e IWA',
            'resumen' => 'Libro, H06. No se hacen todas: la que contesta la pregunta del caso y cumple sus requisitos (T05). Se evalúa cómo se hizo la que se hizo.',
            'pasos' => [
                'SISI: portador continuo 20 dB sobre el umbral; 8 a 10 incrementos de 5 dB de familiarización; 20 de 1 dB, volviendo al portador, uno cada 5 s más o menos; en cada oído con pérdida sensorioneural; ruido en el otro oído si el tono cruza.',
                'Fowler: instrucción "Dos pitos", un canal en cada oído en Alternado, desde los umbrales. La referencia sube 20 dB y queda fija; el oído en estudio sube de 5 en 5 hasta que suenan iguales. Se repite de 20 en 20 hasta cerca del LDL o del máximo. Se pregunta por diploacusia.',
                'Reger: lo mismo en un oído, entre una frecuencia conservada (referencia) y otra 20 a 40 dB peor; "¿El primero o el segundo?".',
                'IWA: vibrador en la frente, desde el umbral óseo, de 5 en 5 preguntando dónde lo oye, hasta que el Weber cambie de lado o el máximo de la vía ósea.',
            ],
            'usa' => ['Sección "Reclutamiento" de la técnica de la audiometría (AudiometriaSupraliminar), que ven el docente y el alumno.'],
            'fuentes' => [],
            'nota' => 'Lo que debería anotar sale de lo que contestó el paciente (el % del SISI, los pares igualados del Fowler y su lectura), con el caso al lado para el docente. Hacer más de una prueba de reclutamiento es un aviso, no descuenta.',
        ],
        'T13' => [
            'titulo' => 'Emisiones otoacústicas',
            'resumen' => 'Libro, H09. Se evalúa desde el informe que sube la app (todavía sin registro acción por acción).',
            'pasos' => [
                'Cada prueba que se hace, en los dos oídos, y cada captura hasta el final (no detenida a medias).',
                'TEOAE: click no lineal a 80 dB SPL.',
                'DPOAE: L1/L2 65/55 dB SPL y DP-grama de 1 a 8 kHz (al menos 1, 2, 3, 4, 6 y 8 kHz).',
                'SOAE: registro en silencio de 30 s o más.',
                'La conclusión en términos de función coclear (células ciliadas externas), nunca de audición ni de umbral.',
            ],
            'usa' => ['Examen "Emisiones otoacústicas" de la técnica de la atención (InformeEquiposTecnica).'],
            'fuentes' => [],
            'nota' => 'Nivel y modo del click se eligen en la app desde el 2026-10-15 (arrancan al azar); los informes anteriores no se juzgan en eso. El orden SOAE-TEOAE-DPOAE, el chequeo de sonda y la otoscopía previa no quedan en el informe (TODO 82).',
        ],
        'T14' => [
            'titulo' => 'AABR de tamizaje',
            'resumen' => 'Libro, H10 §El AABR de tamizaje. Desde el informe.',
            'pasos' => [
                'Los dos oídos, a nivel fijo de 35 dB nHL sin subirlo.',
                'Sonda sellada antes de registrar.',
                'Dejar terminar el registro: hasta el criterio del equipo o el máximo de barridos.',
                'La conclusión dice pasa o refiere por oído (no "hipoacusia") y, si refiere, la conducta (rescreening o ABR diagnóstico).',
            ],
            'usa' => ['Examen "AABR" de la técnica de la atención (InformeEquiposTecnica).'],
            'fuentes' => [],
            'nota' => 'La impedancia del AABR es fija en la app (TODO 71): no se evalúa.',
        ],
        'T15' => [
            'titulo' => 'ASSR (potenciales de estado estable)',
            'resumen' => 'Libro, H13. Desde el informe.',
            'pasos' => [
                'Activo en Cz, referencias en las mastoides y tierra en la frente; piel preparada en un solo sentido, con alcohol y sin irritar.',
                'Impedancias bajas y parecidas.',
                'Rechazo de artefactos hasta ±40 µV (±20 en el lactante).',
                '500 Hz, 1, 2 y 4 kHz en los dos oídos, cada nivel hasta que el registro sea concluyente.',
                'El informe da los umbrales en dB nHL y en dB eHL.',
            ],
            'usa' => ['Examen "ASSR" de la técnica de la atención (InformeEquiposTecnica).'],
            'fuentes' => [],
            'nota' => 'La secuencia de niveles (subir de 20 en 20 sin respuesta, bajar de 10 en 10) no queda en el informe, solo el último nivel de cada portadora: falta registro (TODO 82).',
        ],
        'T16' => [
            'titulo' => 'Polisomnografía y poligrafía respiratoria',
            'resumen' => 'Libro, H31. Desde el informe POLISOMNOGRAFIA y la noche de verdad que la app manda aparte (report_verdad).',
            'pasos' => [
                'El montaje completo del estudio elegido (la poligrafía, sin EEG, EOG ni EMG).',
                'Polisomnografía: biocalibraciones antes de apagar las luces. Poligrafía: al menos 4 h de buena señal.',
                'La noche registrada completa antes de cerrar.',
                'Cada evento marcado existe y con su tipo (obstructiva, central, mixta, hipopnea), y no se pasa ninguna apnea ni hipopnea.',
                'Hipopneas con la regla recomendada (3 % o despertar), y el informe dice cuál usó.',
                'La gravedad por IAH (< 5, 5 a 15, 15 a 30, 30 o más); el informe describe, sin diagnóstico ni tratamiento.',
            ],
            'usa' => ['Examen "Polisomnografía" de la técnica de la atención (PsgTecnica); port de scripts/nasal/revisar_psg.py.'],
            'fuentes' => [],
            'nota' => 'La noche es la del modelo del libro (nasal/sueno.py) con los acomodos del técnico. Los informes de antes del 2026-11-29 la reciben recalculada (scripts/nasal/verdad_psg.py); sin ella se evalúa todo menos los eventos.',
        ],
        'T17' => [
            'titulo' => 'Logoaudiometría: SDT, SRT y discriminación',
            'resumen' => 'Libro, H05 §1-5. De lo fácil a lo exigente: detectar, reconocer, discriminar una lista.',
            'pasos' => [
                'Cada prueba con su instrucción: "Escuche mi voz" (SDT), palabras compuestas (SRT), "Dictar palabras" (discriminación).',
                'SDT: "pa pa pa" 10 dB bajo el mejor umbral tonal de 250 Hz a 4 kHz, subiendo de 5 en 5 hasta que levante la mano.',
                'SRT: desde el SDT, de 5 en 5 con dos palabras por nivel; el primer nivel con una de dos.',
                'Discriminación: lista de 25 bisílabos a SRT + 20, contador limpio antes de cada lista; bajo 92 %, 5 dB más con otra lista, hasta tres; sin pasar el LDL. En los dos oídos.',
                'Ruido de habla en el oído no evaluado si voz − PTP óseo del no evaluado ≥ 45 dB, entre el mínimo (voz − 45 − PTP óseo + PTP aéreo del no evaluado) y el máximo (PTP óseo del evaluado + 45).',
            ],
            'usa' => ['Sección "Logoaudiometría" de la técnica de la audiometría (AudiometriaLogo).'],
            'fuentes' => [],
            'nota' => 'El registro no guarda qué palabra se dictó ni qué repitió el paciente: la cuenta del alumno no se verifica palabra por palabra, y el SRT que anotó no se conoce (la concordancia SRT-PTP queda para el docente). Al lado va lo del caso: SDT, SRT y su curva de discriminación (CaseCharts::pctLogo).',
        ],
        'T18' => [
            'titulo' => 'Stenger',
            'resumen' => 'Libro, H06 §Pérdida no orgánica. Si correspondía lo dice T05; acá, cómo se hizo.',
            'pasos' => [
                'Con la instrucción de los umbrales, sin anunciar otra prueba.',
                'Primero el tono solo al oído bueno, 10 dB sobre su umbral.',
                'Después a los dos oídos a la vez: el bueno 10 dB sobre su umbral y el malo 10 dB bajo el umbral informado.',
                'Responde: negativo. No responde: positivo (pérdida no orgánica).',
            ],
            'usa' => ['Sección "Stenger" de la técnica de la audiometría (AudiometriaStenger).'],
            'fuentes' => [],
            'nota' => 'Solo se juzga donde hay al menos 20 dB entre los umbrales informados: dos tonos a la vez con oídos parejos no son un Stenger (T05 lo marca como hecho sin requisito).',
        ],
        'T05' => [
            'titulo' => 'Pruebas que corresponden según el audiograma',
            'resumen' => 'Cada prueba se elige por lo que muestran los umbrales: algunas siempre, otras solo con un requisito.',
            'pasos' => [
                'Toda audiometría lleva logoaudiometría, salvo una pérdida profunda en los dos oídos (promedio de 90 dB o más).',
                'Con una pérdida sensorioneural asimétrica (15 dB o más en dos frecuencias seguidas de 500 a 4000 Hz) se busca adaptación: Carhart, Rosemberg o STAT.',
                'Con una pérdida unilateral que no calza con el resto del examen se hace el Stenger.',
                'Fowler: en una frecuencia con un oído normal y el otro al menos 20 dB peor. En una pérdida simétrica no hay oído de referencia.',
                'Reger: en el mismo oído, una frecuencia normal y otra entre 20 y 40 dB peor.',
                'Stenger: en una frecuencia con al menos 20 dB de diferencia entre oídos.',
                'SISI y las pruebas de adaptación solo aportan donde hay pérdida sensorioneural: en un oído normal o con una conductiva no hacen falta.',
                'Umbrales óseos solo en los oídos con la vía aérea alterada (T02) y tinnitumetría solo con acúfeno no pulsátil (T03).',
            ],
            'usa' => [
                'Indicador "Pruebas que correspondían" de la atención (AudiometriaPertinencia), que ven el docente y el alumno. Lo indicado que falta y lo hecho sin su requisito descuentan; lo hecho sin necesidad es advertencia.',
            ],
            'fuentes' => [],
            'nota' => 'El audiograma que manda es el que da el paciente, el que ve el alumno. Los cortes (20 dB de normalidad, 15 dB de gap y de asimetría, 20 a 40 dB del Reger) están en docs/decisiones.md, "Pruebas que correspondían".',
        ],
    ];

    /**
     * Ficha de cada fuente de las técnicas, una sola vez: TECNICAS solo dice
     * qué pasos respalda. Revisadas el 2026-10-08 (investigación en
     * docs/investigacion/tecnica_audiometria_tonal/informe.md).
     */
    public const FUENTES_TECNICAS = [
        'ISP2018' => [
            'cita' => 'Instituto de Salud Pública de Chile. Guía Técnica para la Evaluación Auditiva de Vigilancia de la Salud de los Trabajadores Expuestos Ocupacionalmente a Ruido, v2.0. Aprobada por Res. Ex. N° 740 del 21-03-2018.',
            'enlace' => 'https://multimedia.3m.com/mws/media/1571671O',
            'nota' => 'Es la guía que exige la SUSESO para la vigilancia ocupacional; solo cubre la vía aérea. Copia alojada por 3M: no se encontró la URL oficial en ispch.cl.',
        ],
        'ISP2012' => [
            'cita' => 'Instituto de Salud Pública de Chile (2012). Guía Técnica para la Evaluación Auditiva de los Trabajadores Expuestos Ocupacionalmente a Ruido, v1.0. §2: Evaluación Audiológica Médico Legal.',
            'enlace' => 'https://multimedia.3m.com/mws/media/1571670O',
            'nota' => 'Única fuente chilena oficial leída sobre vía ósea y batería. No se pudo confirmar si la §2 sigue vigente: la versión de 2018 ya no trae ese procedimiento. Copia alojada por 3M.',
        ],
        'PREXOR' => [
            'cita' => 'Ministerio de Salud de Chile (2013). Protocolo sobre normas mínimas para el desarrollo de programas de vigilancia de la pérdida auditiva por exposición a ruido en los lugares de trabajo (PREXOR). Norma Técnica N° 156, D.Ex. N° 1052.',
            'enlace' => 'https://educa.saludpublica.uchile.cl/espsystem/files/t/asignaturas_bibliografia/8418/archivos/Prortocolo_de_Exposicion_Ocupacional_Ruido%20PREXOR.pdf',
        ],
        'ASHA2005' => [
            'cita' => 'American Speech-Language-Hearing Association (2005). Guidelines for Manual Pure-Tone Threshold Audiometry.',
            'enlace' => 'https://www.asha.org/policy/gl2005-00014/',
        ],
        'BSA2018' => [
            'cita' => 'British Society of Audiology (2018). Recommended Procedure: Pure-tone air-conduction and bone-conduction threshold audiometry with and without masking (OD104-32).',
            'enlace' => 'https://www.thebsa.org.uk/wp-content/uploads/2024/01/Recommended-Procedure-Pure-Tone-Audiometry-2018.pdf',
        ],
        'ISO1989' => [
            'cita' => 'ISO 8253-1:1989. Acoustics -- Audiometric test methods -- Part 1: Basic pure tone air and bone conduction threshold audiometry.',
            'enlace' => 'https://cdn.standards.iteh.ai/samples/15356/38da68db4ff04c24992d32a095ec0a7e/ISO-8253-1-1989.pdf',
            'nota' => 'Edición anulada por la ISO 8253-1:2010. Se cita porque es la que se pudo leer completa.',
        ],
        'ISO2010' => [
            'cita' => 'ISO 8253-1:2010. Acoustics -- Audiometric test methods -- Part 1: Pure-tone air and bone conduction audiometry.',
            'enlace' => 'https://www.iso.org/standard/43601.html',
            'nota' => 'Edición vigente. Solo se leyeron las cláusulas 1 a 5 (vista previa); el procedimiento (6.2) y la vía ósea (8) son de pago.',
        ],
        'NTP285' => [
            'cita' => 'Instituto Nacional de Seguridad y Salud en el Trabajo (1992). NTP 285: Audiometría tonal liminar: vía ósea y enmascaramiento.',
            'enlace' => 'https://www.insst.es/documentacion/colecciones-tecnicas/ntp-notas-tecnicas-de-prevencion/8-serie-ntp-numeros-261-a-295-ano-1992/ntp-285-audiometria-tonal-liminar-via-osea-y-enmascaramiento',
        ],
    ];

    /** Las fuentes de una técnica con su ficha completa y qué pasos respaldan. */
    public static function fuentesTecnica(string $tid): array
    {
        $out = [];
        foreach (self::TECNICAS[$tid]['fuentes'] ?? [] as $fid => $f) {
            $out[$fid] = (self::FUENTES_TECNICAS[$fid] ?? []) + $f;
        }
        return $out;
    }

    /**
     * Bibliografía de cada cuadro de CaseProfile::SCENARIOS, por clave.
     * Cada cita: eje, cita, enlace, respalda (qué valor), coincide
     * (si / parcial / no), nota y verificada. Un cuadro que no está acá es
     * una decisión de diseño sin bibliografía todavía. Las citas viven en
     * BibliografiaPatologias (son muchas para este archivo).
     */
    public const PATOLOGIAS = BibliografiaPatologias::CITAS;

    /** Nombre de cada eje de un cuadro, en el orden en que se muestran. */
    public const EJES = [
        'sn_shape' => 'Forma de la vía ósea (dB por frecuencia)',
        'sn_scale' => 'Escala de la forma ósea',
        'gap_shape' => 'Forma del gap aéreo-óseo (dB por frecuencia)',
        'gap_scale' => 'Escala del gap',
        'gap_max_db' => 'Techo del gap (dB)',
        'max_db' => 'Techo del promedio BIAP (dB HL)',
        'grados' => 'Grados posibles',
        'cce_pct' => 'Proporción coclear del daño (%)',
        'retro' => 'Patrón retrococlear del ABR',
        'z' => 'Timpanograma',
        'etf' => 'Función tubaria',
        'volumen_cae' => 'Volumen del conducto (ECV)',
        'vemp' => 'VEMP',
        'ecochg' => 'Electrococleografía',
        'tinnitus' => 'Acúfeno',
        'conciencia' => 'Conciencia del problema (entrevista)',
        'lateralidad' => 'Sugerencia para el otro oído',
        'contralateral' => 'Oído contrario que exige el cuadro',
    ];

    /** Prefijo de la nota de una cita donde el generador difiere a propósito. */
    public const PREFIJO_DECISION = 'Decisión docente:';

    /**
     * Lo que el generador muestra SIEMPRE de una forma y en la realidad no
     * siempre es así: el Ménière con ECochG alterada, la EM con VEMP
     * alterado, el schwannoma con ABR alterado. El criterio es enseñar el
     * cuadro típico y patológico, y la fracción normal la da el docente en
     * la teoría. Para eso la tiene que tener a la vista, no enterrada en la
     * nota de una cita: la página la muestra arriba de cada cuadro y junta
     * en una sección.
     *
     * Sale de las citas cuya nota empieza con PREFIJO_DECISION, así que no
     * hay una segunda lista que mantener.
     *
     * @return array<string, array<int, array{eje:string, texto:string, cita:string}>>
     */
    public static function decisiones(): array
    {
        $out = [];
        foreach (self::PATOLOGIAS as $clave => $citas) {
            foreach ($citas as $c) {
                $nota = (string) ($c['nota'] ?? '');
                if (strpos($nota, self::PREFIJO_DECISION) !== 0) {
                    continue;
                }
                $out[$clave][] = [
                    'eje' => (string) $c['eje'],
                    'texto' => trim(substr($nota, strlen(self::PREFIJO_DECISION))),
                    'cita' => (string) $c['cita'],
                ];
            }
        }
        return $out;
    }

    /**
     * Los cuadros del generador (CaseProfile::SCENARIOS) con el porqué de
     * cada eje.
     *
     * El porqué NO se copia: se lee de los comentarios que tiene cada
     * cuadro en CaseProfile.php, que es donde se escribe al tomar la
     * decisión. Un comentario va con los ejes de la línea que lo sigue
     * ('grados', 'max_db' y 'gap_max_db' suelen ir juntos porque se
     * deciden juntos). Así lo que ve el docente es siempre lo que hace el
     * generador, sin una segunda copia que se quede vieja.
     *
     * Devuelve ['categorias' => [cat => intro], 'cuadros' => [clave => [
     *   'label', 'categoria', 'filas' => [['ejes' => [...], 'porque' => '']]]]].
     */
    public static function cuadros(): array
    {
        $lineas = file(__DIR__ . '/CaseProfile.php', FILE_IGNORE_NEW_LINES) ?: [];
        $categorias = [];
        $comentarios = [];
        $introGrupo = [];
        $actual = null;
        $pendiente = [];
        $dentro = false;
        foreach ($lineas as $l) {
            if (!$dentro) {
                $dentro = strpos($l, 'public const SCENARIOS = [') !== false;
                continue;
            }
            if (preg_match('/^    \];/', $l)) {
                break;
            }
            if (preg_match('/^ {8}\/\/ ?(.*)$/', $l, $m)) {
                if (strpos($m[1], '---') === 0) {
                    $introGrupo = [];
                } else {
                    $introGrupo[] = trim($m[1]);
                }
                continue;
            }
            if (preg_match("/^ {8}'([a-z0-9_]+)' => \\[$/", $l, $m)) {
                $actual = $m[1];
                $comentarios[$actual] = [];
                $pendiente = [];
                if ($introGrupo) {
                    $categoria = CaseProfile::SCENARIOS[$actual]['categoria'] ?? '';
                    $categorias[$categoria] = trim(($categorias[$categoria] ?? '') . ' ' . implode(' ', $introGrupo));
                    $introGrupo = [];
                }
                continue;
            }
            if ($actual === null) {
                continue;
            }
            if (preg_match('/^ {12}\/\/ ?(.*)$/', $l, $m)) {
                $pendiente[] = trim($m[1]);
                continue;
            }
            if (preg_match("/^ {12}'/", $l) && preg_match_all("/(?:^ {12}|, )'([a-z_]+)' =>/", $l, $mm)) {
                $comentarios[$actual][] = ['ejes' => $mm[1], 'porque' => implode(' ', $pendiente)];
                $pendiente = [];
            }
        }

        $cuadros = [];
        foreach (CaseProfile::SCENARIOS as $clave => $sc) {
            $filas = [];
            $vistos = [];
            foreach ($comentarios[$clave] ?? [] as $fila) {
                $ejes = array_values(array_filter($fila['ejes'], static function ($e) use ($sc) {
                    return isset(self::EJES[$e]) && array_key_exists($e, $sc);
                }));
                if ($ejes === [] && $fila['porque'] === '') {
                    continue;
                }
                if ($ejes === []) {
                    // Comentario sobre el label o la categoría: es el porqué
                    // del cuadro entero, va con el primer eje que siga.
                    $filas[] = ['ejes' => [], 'porque' => $fila['porque']];
                    continue;
                }
                $filas[] = ['ejes' => $ejes, 'porque' => $fila['porque']];
                $vistos = array_merge($vistos, $ejes);
            }
            // Los ejes sin comentario van juntos al final, en una sola fila:
            // son los valores que no necesitaron explicación.
            $sinPorque = [];
            foreach ($filas as $i => $fila) {
                if ($fila['porque'] === '') {
                    $sinPorque = array_merge($sinPorque, $fila['ejes']);
                    unset($filas[$i]);
                }
            }
            foreach (array_keys(self::EJES) as $eje) {
                if (array_key_exists($eje, $sc) && !in_array($eje, $vistos, true)) {
                    $sinPorque[] = $eje;
                }
            }
            $filas = array_values($filas);
            if ($sinPorque) {
                $orden = array_flip(array_keys(self::EJES));
                usort($sinPorque, static function ($a, $b) use ($orden) {
                    return $orden[$a] <=> $orden[$b];
                });
                $filas[] = ['ejes' => $sinPorque, 'porque' => ''];
            }
            $cuadros[$clave] = [
                'label' => $sc['label'],
                'categoria' => $sc['categoria'],
                'filas' => $filas,
            ];
        }
        return ['categorias' => $categorias, 'cuadros' => $cuadros];
    }

    /** Valor de un eje en texto corto: "125:5 250:5 ...", "0.5-1.2", etc. */
    public static function valorEje($v, bool $opciones = false): string
    {
        if ($v === null) {
            return '--';
        }
        if (is_bool($v)) {
            return $v ? 'sí' : 'no';
        }
        if (!is_array($v)) {
            return (string) $v;
        }
        if ($v === []) {
            return 'ninguno';
        }
        $esLista = array_keys($v) === range(0, count($v) - 1);
        if ($esLista) {
            // Dos números son un rango [mín, máx], salvo que el que llama
            // diga que es una lista de opciones (frecuencias del acúfeno).
            $num = !$opciones && count($v) === 2 && is_numeric($v[0]) && is_numeric($v[1]);
            if ($num) {
                return $v[0] == $v[1] ? (string) $v[0] : $v[0] . '-' . $v[1];
            }
            return implode(', ', array_map([self::class, 'valorEje'], $v));
        }
        $partes = [];
        foreach ($v as $k => $x) {
            if (is_int($k) && $k >= 125) {
                $partes[] = ($k >= 1000 ? ($k / 1000) . 'k' : $k) . ':' . self::valorEje($x);
            } else {
                $nombre = $k === 'lat_ms' ? 'latencia +ms' : $k;
                $partes[] = $nombre . ' ' . self::valorEje($x, in_array($k, ['frecuencia', 'ruido', 'type'], true));
            }
        }
        return implode(is_int(array_key_first($v)) ? ' ' : ' · ', $partes);
    }

    /**
     * Fuentes de una sección, cada una con su ficha y 'usa' (lista de a
     * qué corresponde). En el ABR, las de la planilla que no respaldan
     * ningún número quedan aparte (ver sinUsoAbr).
     */
    public static function fuentes(string $seccion): array
    {
        switch ($seccion) {
            case 'abr':
                $usos = self::usosAbr();
                $out = [];
                foreach (self::fichasAbr() as $fid => $f) {
                    if (!empty($usos[$fid])) {
                        $out[$fid] = $f + ['usa' => $usos[$fid]];
                    }
                }
                return $out + self::ABR_COMPLEMENTARIAS;
            case 'ecochg':
                $out = [];
                foreach (EcochgReferences::FUENTES as $fid => $f) {
                    $usa = [];
                    foreach (EcochgReferences::LIMITES as $lim) {
                        if (in_array($fid, $lim['fuentes'], true)) {
                            $usa[] = $lim['label'] . ' (' . $lim['valor'] . ').';
                        }
                    }
                    $out[$fid] = $f + ['usa' => $usa];
                }
                return $out;
            case 'central':
                $out = [];
                foreach (CentralReferences::FUENTES as $fid => $f) {
                    $usa = [];
                    foreach (CentralReferences::LIMITES as $lim) {
                        if (in_array($fid, $lim['fuentes'], true)) {
                            $usa[] = $lim['label'] . ' (' . $lim['valor'] . ').';
                        }
                    }
                    foreach (CentralReferences::CUADROS as $clave => $cuadro) {
                        if (in_array($fid, $cuadro['fuentes'], true)) {
                            $label = CaseProfile::CENTRAL_SCENARIOS[$clave]['label'] ?? $clave;
                            $usa[] = 'Cuadro central «' . $label . '»: ' . $cuadro['respalda'];
                        }
                    }
                    $out[$fid] = $f + ['usa' => $usa];
                }
                return $out;
            case 'tamizaje':
                return self::TAMIZAJE;
            case 'acumetria':
                return self::ACUMETRIA;
            case 'impedanciometria':
                return self::IMPEDANCIOMETRIA;
            case 'normas':
                return self::NORMAS;
        }
        return [];
    }

    /** Fuentes de la planilla ABR que no respaldan ningún número de la app. */
    public static function sinUsoAbr(): array
    {
        $usos = self::usosAbr();
        $out = [];
        foreach (self::fichasAbr() as $fid => $f) {
            if (empty($usos[$fid])) {
                $out[$fid] = $f;
            }
        }
        return $out;
    }

    private static function fichasAbr(): array
    {
        $fichas = AbrReferences::FUENTES;
        ksort($fichas);
        return $fichas;
    }

    /**
     * A qué corresponde cada fuente de la planilla: el anclaje del set de
     * fábrica y los sets publicados se leen de AbrReferences (así no se
     * desincronizan), y se les suma USO_ABR.
     */
    private static function usosAbr(): array
    {
        $poblacion = [
            'adult_male' => 'adulto hombre', 'adult_female' => 'adulto mujer',
            'child' => 'niño (3-17)', 'toddler' => 'primera infancia (1-3)',
            'neonate' => 'neonato', 'infant' => 'lactante (3-12 meses)',
            'elderly_male' => 'adulto mayor hombre',
            'elderly_female' => 'adulto mayor mujer',
        ];
        $medida = ['lat' => 'Latencias', 'amp' => 'Amplitudes'];

        $anclas = [];
        foreach (AbrReferences::ANCLAJE as $pop => $porMedida) {
            foreach ($porMedida as $que => $fid) {
                $anclas[$fid][$que][] = $poblacion[$pop] ?? $pop;
            }
        }
        $usos = [];
        foreach ($anclas as $fid => $porMedida) {
            foreach ($porMedida as $que => $pops) {
                $usos[$fid][] = $medida[$que] . ' normales del set de fábrica: '
                    . implode(', ', array_unique($pops)) . '.';
            }
        }
        foreach (AbrReferences::SETS as $set) {
            $usos[$set['fuente']][] = 'Set publicado "' . $set['label'] . '" (selector de autor del caso).';
        }
        foreach (self::USO_ABR as $fid => $lista) {
            foreach ($lista as $uso) {
                $usos[$fid][] = $uso;
            }
        }
        unset($usos['calculada']);
        return $usos;
    }
}
