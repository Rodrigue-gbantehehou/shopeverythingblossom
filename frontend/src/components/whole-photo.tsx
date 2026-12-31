import Image, { type ImageProps } from "next/image";

/**
 * Shows a photo of any shape in a frame of a fixed shape, with at most a tenth of it cut.
 * The space around it is filled with the same photo, blurred: both use the same address, so it is downloaded once.
 */
export function WholePhoto(props: Omit<ImageProps, "fill">) {
  return <>
    <Image src={props.src} alt="" aria-hidden="true" fill sizes={props.sizes} loading={props.priority ? "eager" : props.loading} className="photo-backdrop" />
    <Image {...props} alt={props.alt} fill className="photo-whole" />
  </>;
}
