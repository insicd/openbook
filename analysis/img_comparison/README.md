# Miniature dei post · confronto PHP/GD

Aprire [index.html](index.html) direttamente dal disco in un browser con supporto AVIF. Scegliere una foto e due formati, poi trascinare il divisore. I file e i [campioni delle misure](results.js) sono locali.

## Budget per fotografia

Il limite è il numero esatto di byte del JPEG 88 ottenuto dagli stessi pixel, anche per il gabbiano che in origine è un PNG. Nel comparatore, **Confronta i due massimi** seleziona il livello più alto di ciascun codec entro questo limite per la foto visualizzata.

| Foto | JPEG 88 (byte) | WebP massimo | Livello successivo | AVIF massimo | Livello successivo |
| --- | ---: | ---: | ---: | ---: | ---: |
| Lago | 65.129 | 90 · 61.878 B | 91 · 67.186 B | 83 · 64.791 B | 84 · 72.387 B |
| Gabbiano | 26.543 | 95 · 22.770 B | 96 · 29.822 B | 86 · 26.053 B | 87 · 28.740 B |
| Einstein | 80.896 | 91 · 78.598 B | 92 · 82.320 B | 84 · 80.109 B | 85 · 84.776 B |

Sul lago AVIF 84 e WebP 91 sforano il budget. Fra le tre nuove impostazioni fisse, solo AVIF 80 rimane sotto il limite su tutte le foto. Sul gabbiano il suo SSIM Y è leggermente inferiore a JPEG 88. I livelli massimi specifici per foto danno ad AVIF il punteggio più alto su tutti e tre i soggetti, con un tempo di codifica superiore a WebP.

## Risultati

PHP 8.5.14, GD 2.3.3, macOS arm64. Dimensioni in KiB (1.024 byte), mediana della sola codifica in millisecondi. PNG è il riferimento senza perdita. In grassetto il JPEG usato come budget.

### Lago · 640 × 480

| Formato | KiB | ms | SSIM Y |
| --- | ---: | ---: | ---: |
| PNG | 457,15 | 68,20 | 1,00000 |
| **JPEG 88** | 63,60 | 0,75 | 0,96895 |
| WebP 80 | 35,53 | 16,95 | 0,95191 |
| WebP 88 | 52,87 | 18,92 | 0,97544 |
| WebP 90 | 60,43 | 19,54 | 0,97982 |
| WebP 91 | 65,61 | 20,09 | 0,98267 |
| AVIF 50 | 24,65 | 35,76 | 0,94381 |
| AVIF 60 | 35,88 | 38,70 | 0,96526 |
| AVIF 70 | 44,40 | 43,28 | 0,97449 |
| AVIF 80 | 57,49 | 49,54 | 0,98298 |
| AVIF 83 | 63,27 | 53,48 | 0,98573 |
| AVIF 84 | 70,69 | 56,43 | 0,98872 |

### Gabbiano · 640 × 480

| Formato | KiB | ms | SSIM Y |
| --- | ---: | ---: | ---: |
| PNG | 340,13 | 95,12 | 1,00000 |
| **JPEG 88** | 25,92 | 0,64 | 0,98534 |
| WebP 80 | 6,37 | 11,25 | 0,97342 |
| WebP 88 | 10,97 | 12,76 | 0,97990 |
| WebP 91 | 14,03 | 13,47 | 0,98236 |
| WebP 95 | 22,24 | 15,37 | 0,98584 |
| AVIF 50 | 6,67 | 15,07 | 0,97574 |
| AVIF 60 | 9,05 | 15,84 | 0,97879 |
| AVIF 70 | 11,78 | 17,21 | 0,98139 |
| AVIF 80 | 16,47 | 19,91 | 0,98433 |
| AVIF 84 | 22,73 | 23,94 | 0,98649 |
| AVIF 86 | 25,44 | 25,76 | 0,98724 |

### Albert Einstein · 517 × 640

| Formato | KiB | ms | SSIM Y |
| --- | ---: | ---: | ---: |
| PNG | 333,14 | 42,46 | 1,00000 |
| **JPEG 88** | 79,00 | 0,81 | 0,98143 |
| WebP 80 | 45,63 | 18,27 | 0,97165 |
| WebP 88 | 65,08 | 20,25 | 0,98338 |
| WebP 91 | 76,76 | 21,55 | 0,98768 |
| AVIF 50 | 30,01 | 40,32 | 0,96124 |
| AVIF 60 | 42,77 | 42,65 | 0,97509 |
| AVIF 70 | 51,45 | 44,80 | 0,98066 |
| AVIF 80 | 64,21 | 52,15 | 0,98620 |
| AVIF 84 | 78,23 | 59,04 | 0,99020 |

## Metodo

[benchmark.php](benchmark.php) decodifica ciascuna sorgente una volta e usa il ridimensionamento GD di OpenBook per portare il lato maggiore a 640 pixel mantenendo le proporzioni. Ogni codifica parte dagli stessi pixel, senza passaggi intermedi con perdita. JPEG e WebP 88 riprendono le impostazioni del server. Per AVIF si usa la velocità predefinita di GD.

Per ciascun codec la ricerca parte da qualità 100 e scende di un punto fino al primo file che rientra nel budget. La ricerca è esclusa dai tempi riportati. Le misure riguardano tre fotografie opache, senza testi o trasparenze.

Un giro di riscaldamento e 21 misure per formato, con ordine ruotato. Il tempo include il recupero dei byte dal buffer PHP. Sono esclusi lettura, ridimensionamento, scrittura su disco, decodifica di verifica e calcolo della metrica. Il tempo trascorso dipende dal carico locale. Le API web e la federazione non sono coinvolte.

SSIM Y confronta la miniatura decodificata con i pixel prima della compressione, su blocchi completi 8 × 8 senza sovrapposizione (escluse dalla metrica le ultime cinque colonne del ritratto), con luminanza 0,299 R + 0,587 G + 0,114 B e momenti di popolazione. 1 indica identità di luminanza. La metrica non valuta il colore e non sostituisce il confronto visivo. I livelli di qualità dei diversi encoder non sono equivalenti.

## Sorgenti e riproduzione

Le prime due foto sono su Wikimedia Commons con [licenza CC0](https://creativecommons.org/publicdomain/zero/1.0/).

- [Der Königssee in den Alpen](https://commons.wikimedia.org/wiki/File:Der_K%C3%B6nigssee_in_den_Alpen.jpg), Kh4rv3t, JPEG 4.160 × 3.120.
- [Seagull](https://commons.wikimedia.org/wiki/File:Seagull.png), Bst9jkj, PNG 4.192 × 3.144.

Il [ritratto di Albert Einstein](https://commons.wikimedia.org/wiki/File:Albert_Einstein_(LOC).jpg) di Orren Jack Turner, circa 1947, è un JPEG monocromatico da 4.604 × 5.703 pixel. La [Library of Congress](https://www.loc.gov/pictures/item/2004671908/) non indica restrizioni note alla pubblicazione.

Gli originali sono esclusi da Git. Da una copia pulita, entrare in `analysis/img_comparison` e scaricarli una volta.

```sh
curl -fLsS 'https://upload.wikimedia.org/wikipedia/commons/d/d0/Der_K%C3%B6nigssee_in_den_Alpen.jpg' -o lake.jpg
curl -fLsS 'https://upload.wikimedia.org/wikipedia/commons/9/9a/Seagull.png' -o Seagull.png
curl -fLsS 'https://upload.wikimedia.org/wikipedia/commons/2/2d/Albert_Einstein_%28LOC%29.jpg' -o einstein.jpg
```

Per ripetere le prove con PHP CLI e GD dotato di JPEG, PNG, WebP e AVIF eseguire `php benchmark.php`. Vengono sovrascritti i file delle miniature e results.js. La tabella di questo documento conserva le misure iniziali.
