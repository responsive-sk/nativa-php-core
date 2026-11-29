/**
 * gallery-lightbox.ts: one lightbox for every theme's gallery block.
 *
 * The gallery block renders real anchors to the full image, with
 * `data-gallery` on the container and `data-gallery-link` on each thumbnail.
 * That is the no-JS fallback and the whole contract: this module does not read
 * a theme prefix, so every theme that renders the block gets the same
 * behaviour from one copy. A theme changes colours through the `--ngl-*`
 * variables rather than through a second implementation.
 *
 * The TypeScript target is ES2015, so optional chaining and nullish
 * coalescing compile away and the emitted bundle keeps the Chrome 70 baseline.
 * The classes carry the `ngl-` prefix (Nativa gallery lightbox) because they
 * are shared between this file and its stylesheet, not a theme's vocabulary.
 */

type Lightbox = {
    root: HTMLDivElement
    image: HTMLImageElement
    caption: HTMLElement
    close: HTMLButtonElement
    previous: HTMLButtonElement
    next: HTMLButtonElement
}

const BODY_CLASS = 'ngl-lightbox-open'
const locale = (document.documentElement.lang || 'sk').toLowerCase()
const slovak = 0 === locale.indexOf('sk')
const labels = {
    close: slovak ? 'Zavrieť galériu' : 'Close gallery',
    previous: slovak ? 'Predchádzajúci obrázok' : 'Previous image',
    next: slovak ? 'Nasledujúci obrázok' : 'Next image',
    gallery: slovak ? 'Galéria obrázkov' : 'Image gallery',
}

let lightbox: Lightbox | null = null
let links: HTMLAnchorElement[] = []
let index = 0
let lastFocused: HTMLElement | null = null

function createButton(className: string, label: string, text: string): HTMLButtonElement {
    const button = document.createElement('button')

    button.type = 'button'
    button.className = className
    button.setAttribute('aria-label', label)
    button.textContent = text

    return button
}

function createLightbox(): Lightbox {
    const root = document.createElement('div')
    const figure = document.createElement('figure')
    const image = document.createElement('img')
    const caption = document.createElement('figcaption')
    const close = createButton('ngl-lightbox__close', labels.close, '\u00d7')
    const previous = createButton('ngl-lightbox__nav ngl-lightbox__nav--prev', labels.previous, '\u2039')
    const next = createButton('ngl-lightbox__nav ngl-lightbox__nav--next', labels.next, '\u203a')

    root.className = 'ngl-lightbox'
    root.setAttribute('role', 'dialog')
    root.setAttribute('aria-modal', 'true')
    root.setAttribute('aria-label', labels.gallery)
    root.hidden = true

    figure.className = 'ngl-lightbox__figure'
    image.className = 'ngl-lightbox__image'
    image.alt = ''
    caption.className = 'ngl-lightbox__caption'

    figure.append(image, caption)
    root.append(close, previous, figure, next)
    document.body.append(root)

    root.addEventListener('click', (event: MouseEvent): void => {
        if (event.target === root) {
            closeLightbox()
        }
    })
    close.addEventListener('click', closeLightbox)
    previous.addEventListener('click', (): void => step(-1))
    next.addEventListener('click', (): void => step(1))

    return { root, image, caption, close, previous, next }
}

function currentLink(): HTMLAnchorElement | null {
    return links[index] ?? null
}

function render(): void {
    const box = lightbox
    const link = currentLink()

    if (null === box || null === link) {
        return
    }

    const thumbnail = link.querySelector('img')
    const label = link.title || thumbnail?.alt || ''

    box.image.src = link.href
    box.image.alt = label
    box.caption.textContent = label

    const many = links.length > 1
    box.previous.hidden = !many
    box.next.hidden = !many
}

function step(offset: number): void {
    if (links.length < 2) {
        return
    }

    index = (index + offset + links.length) % links.length
    render()
}

function openLightbox(gallery: HTMLElement, link: HTMLAnchorElement): void {
    const galleryLinks = Array.from(gallery.querySelectorAll<HTMLAnchorElement>('a[data-gallery-link]'))
        .filter((candidate): boolean => null !== candidate.querySelector('img'))
    const at = galleryLinks.indexOf(link)

    if (at < 0) {
        return
    }

    lightbox ??= createLightbox()
    links = galleryLinks
    index = at
    lastFocused = link

    render()

    lightbox.root.hidden = false
    document.body.classList.add(BODY_CLASS)
    lightbox.close.focus()
}

function closeLightbox(): void {
    if (null === lightbox || lightbox.root.hidden) {
        return
    }

    lightbox.root.hidden = true
    document.body.classList.remove(BODY_CLASS)

    if (null !== lastFocused && lastFocused.isConnected) {
        lastFocused.focus()
    }

    lastFocused = null
}

function onKeydown(event: KeyboardEvent): void {
    if (null === lightbox || lightbox.root.hidden) {
        return
    }

    if ('Escape' === event.key) {
        event.preventDefault()
        closeLightbox()

        return
    }

    if ('ArrowLeft' === event.key) {
        event.preventDefault()
        step(-1)

        return
    }

    if ('ArrowRight' === event.key) {
        event.preventDefault()
        step(1)

        return
    }

    if ('Tab' !== event.key) {
        return
    }

    const focusable = [lightbox.close, lightbox.previous, lightbox.next]
        .filter((button): boolean => !button.hidden)
    const first = focusable[0]
    const last = focusable[focusable.length - 1]

    if (undefined === first || undefined === last) {
        return
    }

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

/**
 * Attach the delegated handlers once. The bundle is deferred, so the document
 * is already parsed; delegation still covers a gallery injected later.
 */
export function initGalleryLightbox(): void {
    document.addEventListener('click', (event: MouseEvent): void => {
        if (!(event.target instanceof Element)) {
            return
        }

        const link = event.target.closest<HTMLAnchorElement>('a[data-gallery-link]')

        if (null === link) {
            return
        }

        const gallery = link.closest<HTMLElement>('[data-gallery]')

        if (null === gallery || null === link.querySelector('img') || '' === link.href) {
            return
        }

        event.preventDefault()
        openLightbox(gallery, link)
    })

    document.addEventListener('keydown', onKeydown)
}
