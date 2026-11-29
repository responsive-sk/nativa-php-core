/**
 * gallery.ts: turn `.oh-gallery` links into a lightbox when JS is available.
 *
 * The markup is server-rendered and each thumbnail is a real anchor to the full
 * image. That stays the fallback: this module only intercepts the click, so a
 * reader without the bundle still gets the photo, and a theme prefix other than
 * `oh-` never matches the selector.
 *
 * The overlay is created once, on first open, so a page with no gallery pays
 * for neither the DOM nor the listeners. Arrow keys, Escape and Tab are handled
 * while it is open, and focus returns to the thumbnail that opened it.
 */

type Lightbox = {
    root: HTMLDivElement
    image: HTMLImageElement
    caption: HTMLElement
    close: HTMLButtonElement
    previous: HTMLButtonElement
    next: HTMLButtonElement
}

const OPEN_CLASS = 'is-open'
const BODY_CLASS = 'oh-lightbox-open'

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
    const close = createButton('oh-lightbox__close', 'Zavrieť galériu', '\u00d7')
    const previous = createButton('oh-lightbox__nav oh-lightbox__nav--prev', 'Predchádzajúci obrázok', '\u2039')
    const next = createButton('oh-lightbox__nav oh-lightbox__nav--next', 'Nasledujúci obrázok', '\u203a')

    root.className = 'oh-lightbox'
    root.setAttribute('role', 'dialog')
    root.setAttribute('aria-modal', 'true')
    root.setAttribute('aria-label', 'Galéria obrázkov')
    root.hidden = true

    figure.className = 'oh-lightbox__figure'
    image.className = 'oh-lightbox__image'
    image.alt = ''
    caption.className = 'oh-lightbox__caption'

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
    const galleryLinks = Array.from(gallery.querySelectorAll<HTMLAnchorElement>('a.oh-gallery__link'))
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
    lightbox.root.classList.add(OPEN_CLASS)
    document.body.classList.add(BODY_CLASS)
    lightbox.close.focus()
}

function closeLightbox(): void {
    if (null === lightbox || lightbox.root.hidden) {
        return
    }

    lightbox.root.hidden = true
    lightbox.root.classList.remove(OPEN_CLASS)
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
 * Attach the delegated click handler once. The bundle is deferred, so the
 * document is already parsed; delegation still covers a gallery injected later.
 */
export function initGallery(): void {
    document.addEventListener('click', (event: MouseEvent): void => {
        if (!(event.target instanceof Element)) {
            return
        }

        const link = event.target.closest<HTMLAnchorElement>('a.oh-gallery__link')

        if (null === link) {
            return
        }

        const gallery = link.closest<HTMLElement>('.oh-gallery')

        if (null === gallery || null === link.querySelector('img') || '' === link.href) {
            return
        }

        event.preventDefault()
        openLightbox(gallery, link)
    })

    document.addEventListener('keydown', onKeydown)
}
