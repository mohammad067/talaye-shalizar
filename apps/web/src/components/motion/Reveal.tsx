"use client";

import { motion } from "framer-motion";
import { clsx } from "clsx";

type RevealDirection = "up" | "down" | "right" | "left" | "none";

interface RevealProps {
  children: React.ReactNode;
  className?: string;
  delay?: number;
  direction?: RevealDirection;
  distance?: number;
  scaleFrom?: number;
  amount?: number;
}

const OFFSETS: Record<RevealDirection, (distance: number) => { x?: number; y?: number }> = {
  up: (distance) => ({ y: distance }),
  down: (distance) => ({ y: -distance }),
  right: (distance) => ({ x: -distance }),
  left: (distance) => ({ x: distance }),
  none: () => ({}),
};

export function Reveal({
  children,
  className,
  delay = 0,
  direction = "up",
  distance = 22,
  scaleFrom = 1,
  amount = 0.18,
}: RevealProps) {
  return (
    <motion.div
      initial={{ opacity: 0, scale: scaleFrom, ...OFFSETS[direction](distance) }}
      whileInView={{ opacity: 1, scale: 1, x: 0, y: 0 }}
      viewport={{ once: true, amount }}
      transition={{ duration: 0.55, delay, ease: [0.16, 1, 0.3, 1] }}
      className={clsx(className)}
    >
      {children}
    </motion.div>
  );
}
