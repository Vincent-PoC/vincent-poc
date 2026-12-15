<!-- EVCS mark: a white map pin holding a charging bolt, on a green-to-teal
     tile ("where the chargers are"). Decorative: the link around it carries
     the name. Same drawing as public/favicon.svg. -->
<script setup lang="ts">
const id = useId()
</script>

<template>
  <svg
    viewBox="0 0 32 32"
    aria-hidden="true"
    focusable="false"
  >
    <defs>
      <linearGradient
        :id="id"
        x1="0"
        y1="0"
        x2="32"
        y2="32"
        gradientUnits="userSpaceOnUse"
      >
        <stop
          offset="0"
          stop-color="#16a34a"
        />
        <stop
          offset="1"
          stop-color="#0f766e"
        />
      </linearGradient>
    </defs>
    <rect
      width="32"
      height="32"
      rx="9"
      :fill="`url(#${id})`"
    />
    <path
      d="M16 4.5c-5 0-9 3.9-9 8.8 0 6 9 14.2 9 14.2s9-8.2 9-14.2c0-4.9-4-8.8-9-8.8z"
      fill="white"
    />
    <path
      d="M17.4 7.6l-5 6.6h3.4l-1.2 5.2 5-6.8h-3.4z"
      :fill="`url(#${id})`"
    />
  </svg>
</template>
