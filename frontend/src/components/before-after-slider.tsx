"use client";

import { useState } from "react";
import Image from "next/image";

export function BeforeAfterSlider({
  beforeSrc,
  afterSrc,
  beforeLabel,
  afterLabel,
  comparisonLabel,
}: {
  beforeSrc: string;
  afterSrc: string;
  beforeLabel: string;
  afterLabel: string;
  comparisonLabel: string;
}) {
  const [position, setPosition] = useState(50);

  return (
    <div className="before-after-card">
      <div className="before-after-stage">
        <Image className="before-after-image" src={afterSrc} alt={afterLabel} fill sizes="(max-width: 760px) 100vw, 50vw" />
        <div className="before-after-reveal" style={{ clipPath: `inset(0 ${100 - position}% 0 0)` }}>
          <Image className="before-after-image" src={beforeSrc} alt={beforeLabel} fill sizes="(max-width: 760px) 100vw, 50vw" />
        </div>
        <span className="before-after-label before-after-label-before">{beforeLabel}</span>
        <span className="before-after-label before-after-label-after">{afterLabel}</span>
        <span className="before-after-handle" style={{ left: `${position}%` }} aria-hidden="true">
          <span><i /><i /></span>
        </span>
        <input
          className="before-after-control"
          type="range"
          min="0"
          max="100"
          value={position}
          aria-label={comparisonLabel}
          onChange={(event) => setPosition(Number(event.currentTarget.value))}
        />
      </div>
    </div>
  );
}
